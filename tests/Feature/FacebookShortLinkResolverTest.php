<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingHoldCheckService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Clipping\FacebookShortLinkResolver;
use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\SandboxSocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * G6: fb.watch / share short links resolve by following redirects
 * server-side (SSRF-hardened: https + exact facebook.com/fb.watch
 * allowlist on every hop, manual redirect handling, hop cap), and
 * numeric-page /posts/<id> links resolve via the post's Graph video
 * attachment. All HTTP is faked; failure always leaves the deal
 * unresolved, never a guessed ID or count.
 */
class FacebookShortLinkResolverTest extends TestCase
{
    use RefreshDatabase;

    // -- redirect following -------------------------------------------------

    public function test_fb_watch_redirect_resolves_to_reel_without_fetching_canonical(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/reel/123456789012345/']),
        ]);

        $resolved = (new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/abc123XYZ/');

        $this->assertSame(['platform' => 'facebook', 'video_id' => '123456789012345'], $resolved);
        // Only the short link was requested; the canonical page is
        // parsed, never fetched.
        Http::assertSentCount(1);
    }

    public function test_share_reel_and_share_video_redirects_resolve(): void
    {
        Http::fake([
            'www.facebook.com/share/r/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/watch/?v=987654321&ref=sharing']),
            'www.facebook.com/share/v/*' => Http::response('', 301, ['Location' => 'https://www.facebook.com/SomePage/videos/555444333/']),
        ]);

        $resolver = new FacebookShortLinkResolver;
        $this->assertSame(
            ['platform' => 'facebook', 'video_id' => '987654321'],
            $resolver->resolveVideo('https://www.facebook.com/share/r/abc123XYZ/'),
        );
        $this->assertSame(
            ['platform' => 'facebook', 'video_id' => '555444333'],
            $resolver->resolveVideo('https://www.facebook.com/share/v/abc123XYZ/'),
        );
    }

    public function test_multi_hop_and_relative_redirects_resolve(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/share/r/abc123XYZ/']),
            'www.facebook.com/share/r/*' => Http::response('', 302, ['Location' => '/reel/123456789012345/']),
        ]);

        $this->assertSame(
            ['platform' => 'facebook', 'video_id' => '123456789012345'],
            (new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/xyz789/'),
        );
        Http::assertSentCount(2);
    }

    public function test_canonical_and_non_facebook_urls_make_no_http_request(): void
    {
        Http::fake();

        $resolver = new FacebookShortLinkResolver;
        $this->assertSame(
            ['platform' => 'facebook', 'video_id' => '123456789012345'],
            $resolver->resolveVideo('https://www.facebook.com/reel/123456789012345/'),
        );
        $this->assertNull($resolver->resolveVideo('https://example.com/post/1'));
        Http::assertNothingSent();
    }

    // -- SSRF negatives -------------------------------------------------------

    public function test_redirect_to_evil_host_is_refused_without_requesting_it(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://evil.example/reel/123456789012345/']),
            '*' => Http::response('', 200),
        ]);

        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/abc123XYZ/'));
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
    }

    public function test_redirect_to_lookalike_and_private_hosts_is_refused(): void
    {
        Http::fake([
            'fb.watch/lookalike' => Http::response('', 302, ['Location' => 'https://www.facebook.com.evil.example/reel/123456789012345/']),
            'fb.watch/private' => Http::response('', 302, ['Location' => 'https://127.0.0.1/reel/123456789012345/']),
            '*' => Http::response('', 200),
        ]);

        $resolver = new FacebookShortLinkResolver;
        $this->assertNull($resolver->resolveVideo('https://fb.watch/lookalike'));
        $this->assertNull($resolver->resolveVideo('https://fb.watch/private'));
        Http::assertSentCount(2);
    }

    public function test_http_downgrade_redirect_is_refused(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'http://www.facebook.com/reel/123456789012345/']),
            '*' => Http::response('', 200),
        ]);

        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/abc123XYZ/'));
        Http::assertSentCount(1);
    }

    public function test_http_initial_short_link_is_never_requested(): void
    {
        Http::fake();

        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('http://fb.watch/abc123XYZ/'));
        Http::assertNothingSent();
    }

    public function test_userinfo_and_nonstandard_port_are_refused(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com:8443/reel/123456789012345/']),
            '*' => Http::response('', 200),
        ]);

        $resolver = new FacebookShortLinkResolver;
        $this->assertNull($resolver->resolveVideo('https://fb.watch/abc123XYZ/'));
        $this->assertNull($resolver->resolveVideo('https://attacker@fb.watch/abc123XYZ/'));
        Http::assertSentCount(1);
    }

    public function test_redirect_loop_is_capped(): void
    {
        Http::fake([
            'fb.watch/loopa' => Http::response('', 302, ['Location' => 'https://fb.watch/loopb']),
            'fb.watch/loopb' => Http::response('', 302, ['Location' => 'https://fb.watch/loopa']),
        ]);

        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/loopa'));
        Http::assertSentCount(2);
    }

    public function test_endless_distinct_redirect_chain_is_capped_at_five_hops(): void
    {
        $n = 0;
        Http::fake(function () use (&$n) {
            $n++;

            return Http::response('', 302, ['Location' => 'https://fb.watch/code'.$n]);
        });

        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/code0'));
        Http::assertSentCount(5);
    }

    public function test_non_redirect_and_connection_failure_return_null(): void
    {
        Http::fake(['fb.watch/gone' => Http::response('gone', 404)]);
        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/gone'));

        Http::fake(function () {
            throw new ConnectionException('offline');
        });
        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/abc123XYZ/'));
    }

    public function test_redirect_to_unresolvable_facebook_page_returns_null(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/SomePage/posts/444555666']),
            'www.facebook.com/*' => Http::response('<html>login</html>', 200),
        ]);

        // A post URL is not a video ID — no guess is made from it.
        $this->assertNull((new FacebookShortLinkResolver)->resolveVideo('https://fb.watch/abc123XYZ/'));
    }

    // -- /posts/<id> via Graph attachment -------------------------------------

    public function test_meta_resolve_post_video_id_reads_video_attachment_target(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => '111222333_444555666',
                'attachments' => ['data' => [
                    ['media_type' => 'photo', 'target' => ['id' => '999888777']],
                    ['media_type' => 'video_inline', 'target' => ['id' => '123456789012345']],
                ]],
            ], 200),
        ]);

        $account = $this->accountWithToken('page-token-abc');
        $videoId = (new MetaGraphSocialApiClient)->resolvePostVideoId($account, '111222333_444555666');

        $this->assertSame('123456789012345', $videoId);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/111222333_444555666')
            && str_contains($request->url(), 'attachments')
            && str_contains($request->url(), 'access_token=page-token-abc'));
    }

    public function test_meta_resolve_post_video_id_returns_null_without_video_attachment(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => '111222333_444555666',
                'object_id' => '999888777',
                'attachments' => ['data' => [
                    ['media_type' => 'photo', 'target' => ['id' => '999888777']],
                ]],
            ], 200),
        ]);

        // object_id here is a photo — never returned as a video ID.
        $this->assertNull((new MetaGraphSocialApiClient)
            ->resolvePostVideoId($this->accountWithToken('tok'), '111222333_444555666'));
    }

    public function test_meta_resolve_post_video_id_errors_and_guards(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['code' => 190, 'message' => 'expired']], 400),
        ]);

        $account = $this->accountWithToken('tok');
        $client = new MetaGraphSocialApiClient;
        $this->assertNull($client->resolvePostVideoId($account, '111222333_444555666'));
        $this->assertSame('disconnected', $account->fresh()->status);

        Http::fake();
        $this->assertNull($client->resolvePostVideoId($account, 'not-a-graph-id'));
        $this->assertNull($client->resolvePostVideoId(null, '111222333_444555666'));
        Http::assertNothingSent();
    }

    // -- wiring: submit / refresh / hold-check --------------------------------

    public function test_submit_post_link_resolves_fb_watch_short_link(): void
    {
        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/reel/123456789012345/']),
        ]);

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $this->fundedDeal(),
            'https://fb.watch/abc123XYZ/',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('facebook', $clipping->post_platform);
        $this->assertSame('123456789012345', $clipping->external_video_id);
        $this->assertSame('https://fb.watch/abc123XYZ/', $clipping->post_url);
    }

    public function test_submit_post_link_resolves_numeric_page_post_via_graph(): void
    {
        config([
            'services.meta.client_id' => 'meta-app-id',
            'services.meta.client_secret' => 'meta-app-secret',
            'trendstar.social.sandbox' => false,
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'attachments' => ['data' => [
                    ['media_type' => 'video_inline', 'target' => ['id' => '123456789012345']],
                ]],
            ], 200),
        ]);

        $deal = $this->fundedDeal();
        $this->connectAccount(User::findOrFail($deal->creator_user_id));

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://www.facebook.com/111222333/posts/444555666',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('facebook', $clipping->post_platform);
        $this->assertSame('123456789012345', $clipping->external_video_id);
    }

    public function test_refresh_backfills_legacy_short_link_deal_and_records_snapshot(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator);
        // Simulate a pre-G6 short-link submission: link stored, ID null.
        $deal->clippingDeal->forceFill([
            'post_url' => 'https://fb.watch/abc123XYZ/',
            'post_platform' => null,
            'external_video_id' => null,
        ])->save();

        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/reel/123456789012345/']),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SandboxSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertSame('123456789012345', $deal->clippingDeal->fresh()->external_video_id);
        $this->assertDatabaseCount('clipping_view_snapshots', 1);
    }

    public function test_refresh_backfills_numeric_page_post_via_graph_then_fetches_views(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator);
        $deal->clippingDeal->forceFill([
            'post_url' => 'https://www.facebook.com/111222333/posts/444555666',
            'post_platform' => null,
            'external_video_id' => null,
        ])->save();

        Http::fake(function ($request) {
            if (str_contains($request->url(), '111222333_444555666')) {
                return Http::response([
                    'attachments' => ['data' => [
                        ['media_type' => 'video_inline', 'target' => ['id' => '123456789012345']],
                    ]],
                ], 200);
            }

            return Http::response(['id' => '123456789012345', 'views' => 42137], 200);
        });

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new MetaGraphSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertSame('123456789012345', $deal->clippingDeal->fresh()->external_video_id);
        $this->assertDatabaseHas('clipping_view_snapshots', ['views_total' => 42137, 'source' => 'api']);
    }

    public function test_refresh_username_page_post_stays_unresolved_without_graph_call(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$creator, $deal] = $this->postedDeal('https://www.facebook.com/SomePage/posts/444555666');
        $this->connectAccount($creator);
        $this->assertNull($deal->clippingDeal->external_video_id);

        Http::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new MetaGraphSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertNull($deal->clippingDeal->fresh()->external_video_id);
        Http::assertNothingSent();
    }

    public function test_hold_check_backfills_legacy_short_link_deal(): void
    {
        [$creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator);
        $deal->clippingDeal->forceFill([
            'post_url' => 'https://fb.watch/abc123XYZ/',
            'post_platform' => null,
            'external_video_id' => null,
        ])->save();

        Http::fake([
            'fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/reel/123456789012345/']),
            'graph.facebook.com/*' => Http::response(['views' => 6000], 200),
        ]);

        $result = (new ClippingHoldCheckService(
            new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]),
        ))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 0], $result);
        $this->assertSame('123456789012345', $deal->clippingDeal->fresh()->external_video_id);
        $this->assertFalse((bool) $deal->clippingDeal->fresh()->fake_view_flagged);
    }

    // -- helpers (same shape as ClippingViewFetchTest) ------------------------

    private function refreshService($client): ClippingViewRefreshService
    {
        return new ClippingViewRefreshService(
            new SocialApiClientResolver(['facebook' => $client]),
            app(ClippingDealService::class),
        );
    }

    private function connectAccount(User $creator): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => $creator->id,
            'platform' => SocialPlatform::Facebook,
            'status' => 'connected',
            'access_token' => 'tok-123',
            'token_expires_at' => now()->addDays(60),
        ]);
    }

    private function accountWithToken(string $token): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'platform' => SocialPlatform::Facebook,
            'status' => 'connected',
            'access_token' => $token,
            'token_expires_at' => now()->addDays(60),
        ]);
    }

    private function fundedDeal(): Deal
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $creator = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        $service = app(ClippingDealService::class);
        $campaign = $service->createCampaign($brand, [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000_minor' => 1200,
            'budget_minor' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ]);
        $application = $service->apply($campaign, $creator);
        $deal = $service->hire($campaign, $application);
        $service->fund($deal);

        return $deal->fresh();
    }

    /** @return array{0: User, 1: Deal} creator + posted deal */
    private function postedDeal(string $postUrl): array
    {
        $deal = $this->fundedDeal();
        $creator = User::findOrFail($deal->creator_user_id);

        app(ClippingDealService::class)->submitPostLink(
            $deal,
            $postUrl,
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        return [$creator, $deal->fresh()];
    }

    /** @return array{0: User, 1: Deal} creator + finalized in_hold deal, 5,000 views counted */
    private function finalizedDeal(string $postUrl): array
    {
        [$creator, $deal] = $this->postedDeal($postUrl);

        app(ClippingDealService::class)->recordSnapshot(
            $deal->clippingDeal, 5000, 'api', CarbonImmutable::parse('2026-12-11 10:00:00'),
        );

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);

        return [$creator, $deal];
    }
}
