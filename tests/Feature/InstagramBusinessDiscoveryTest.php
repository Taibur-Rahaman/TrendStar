<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Clipping\VideoUrlResolver;
use App\Domain\Social\InstagramBusinessDiscoveryClient;
use App\Domain\Social\InstagramSocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WS-2 follow-up (PLAN.md §5.3a): Instagram Business Discovery.
 *
 * From TrendStar's own connected IG Professional account, read another
 * Professional account's Reel view_count by username + permalink
 * match. All HTTP is faked — no live Meta calls.
 *
 * Known definition (PLAN.md §5.3): view_count includes paid views +
 * crossposted Facebook views since Apr 2026.
 */
class InstagramBusinessDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function configureDiscovery(): void
    {
        config([
            'services.meta.instagram_business_account_id' => '17841400008460056',
            'services.meta.instagram_access_token' => 'trendstar-ig-token',
        ]);
    }

    private function fakeDiscoveryMedia(array $media): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'business_discovery' => [
                    'username' => 'creator.bd',
                    'media' => ['data' => $media],
                ],
                'id' => '17841400008460056',
            ], 200),
        ]);
    }

    // -- Client: success / no match / unsupported / dormant / error -------

    public function test_permalink_match_returns_view_count(): void
    {
        $this->configureDiscovery();
        $this->fakeDiscoveryMedia([
            ['id' => '1', 'permalink' => 'https://www.instagram.com/reel/OtherCode99/', 'view_count' => 111],
            ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 42137],
        ]);

        $result = (new InstagramBusinessDiscoveryClient)->fetchReelViews('creator.bd', 'CxYz123AbC');

        $this->assertSame(['status' => 'ok', 'views' => 42137], $result);
        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/17841400008460056')
                && str_contains($request->data()['fields'], 'business_discovery.username(creator.bd)')
                && str_contains($request->data()['fields'], 'view_count')
                && $request->data()['access_token'] === 'trendstar-ig-token';
        });
    }

    public function test_username_prefixed_permalink_also_matches(): void
    {
        $this->configureDiscovery();
        $this->fakeDiscoveryMedia([
            ['id' => '2', 'permalink' => 'https://www.instagram.com/creator.bd/reel/CxYz123AbC/', 'view_count' => 900],
        ]);

        $account = new SocialAccount(['metadata' => ['instagram_username' => '@creator.bd']]);
        $this->assertSame(900, (new InstagramBusinessDiscoveryClient)->fetchVideoViews($account, 'CxYz123AbC'));
        $this->assertTrue((new InstagramBusinessDiscoveryClient)->videoExists($account, 'CxYz123AbC'));
        // Single figure only — no second figure is faked.
        $this->assertNull((new InstagramBusinessDiscoveryClient)->fetchTotalVideoViews($account, 'CxYz123AbC'));
    }

    public function test_no_permalink_match_is_not_found_never_zero(): void
    {
        $this->configureDiscovery();
        $this->fakeDiscoveryMedia([
            ['id' => '1', 'permalink' => 'https://www.instagram.com/reel/OtherCode99/', 'view_count' => 111],
        ]);

        $client = new InstagramBusinessDiscoveryClient;
        $this->assertSame(
            ['status' => 'not_found', 'views' => null],
            $client->fetchReelViews('creator.bd', 'CxYz123AbC'),
        );
        // Not in the recent-media window proves nothing about deletion.
        $account = new SocialAccount(['metadata' => ['instagram_username' => 'creator.bd']]);
        $this->assertNull($client->videoExists($account, 'CxYz123AbC'));
    }

    public function test_personal_account_is_clean_unsupported(): void
    {
        $this->configureDiscovery();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => '(#100) Invalid parameter', 'type' => 'OAuthException', 'code' => 100],
            ], 400),
        ]);

        $client = new InstagramBusinessDiscoveryClient;
        $this->assertSame(
            ['status' => 'unsupported', 'views' => null],
            $client->fetchReelViews('personal.user', 'CxYz123AbC'),
        );
        $account = new SocialAccount(['metadata' => ['instagram_username' => 'personal.user']]);
        $this->assertNull($client->fetchVideoViews($account, 'CxYz123AbC'));
        $this->assertNull($client->videoExists($account, 'CxYz123AbC'));
    }

    public function test_missing_username_is_unsupported_without_http(): void
    {
        $this->configureDiscovery();
        Http::fake();

        $client = new InstagramBusinessDiscoveryClient;
        $this->assertSame('unsupported', $client->fetchReelViews(null, 'CxYz123AbC')['status']);
        $this->assertSame('unsupported', $client->fetchReelViews('bad name!', 'CxYz123AbC')['status']);
        Http::assertNothingSent();
    }

    public function test_not_configured_is_dormant_and_makes_no_http_call(): void
    {
        config([
            'services.meta.instagram_business_account_id' => null,
            'services.meta.instagram_access_token' => null,
        ]);
        Http::fake();

        $client = new InstagramBusinessDiscoveryClient;
        $this->assertFalse(InstagramBusinessDiscoveryClient::isConfigured());
        $this->assertSame(
            ['status' => 'not_configured', 'views' => null],
            $client->fetchReelViews('creator.bd', 'CxYz123AbC'),
        );
        $account = new SocialAccount(['metadata' => ['instagram_username' => 'creator.bd']]);
        $this->assertNull($client->fetchVideoViews($account, 'CxYz123AbC'));
        Http::assertNothingSent();
    }

    public function test_api_error_is_error_and_never_touches_creator_account(): void
    {
        $this->configureDiscovery();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Session expired', 'type' => 'OAuthException', 'code' => 190],
            ], 400),
        ]);

        $creator = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $creator->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'creator-token',
            'metadata' => ['instagram_username' => 'creator.bd'],
            'token_expires_at' => now()->addDays(60),
        ]);

        $client = new InstagramBusinessDiscoveryClient;
        $this->assertSame('error', $client->fetchReelViews('creator.bd', 'CxYz123AbC')['status']);
        $this->assertNull($client->fetchVideoViews($account, 'CxYz123AbC'));

        // The dead token is TrendStar's, not the creator's: their
        // connection must stay untouched.
        $account->refresh();
        $this->assertSame('connected', $account->status);
        $this->assertSame('creator-token', $account->access_token);
    }

    // -- Resolver wiring ----------------------------------------------------

    public function test_resolver_returns_instagram_composite_in_every_config_state(): void
    {
        // PLAN.md §5.3b: creator-connected insights need no
        // project-level config (the creator's Page token is the
        // credential, like TikTok), so the resolver always hands out
        // the Instagram composite in live mode; the composite itself
        // is dormant / not_configured when neither IG route nor a
        // Meta app is available (asserted in
        // InstagramCreatorInsightsTest).
        config(['trendstar.social.sandbox' => false]);
        config(['services.meta.client_id' => null, 'services.meta.client_secret' => null]);
        config([
            'services.meta.instagram_business_account_id' => null,
            'services.meta.instagram_access_token' => null,
        ]);
        $this->assertInstanceOf(
            InstagramSocialApiClient::class,
            (new SocialApiClientResolver)->forPlatform(SocialPlatform::Instagram),
        );

        config(['services.meta.client_id' => 'app-id', 'services.meta.client_secret' => 'app-secret']);
        $this->assertInstanceOf(
            InstagramSocialApiClient::class,
            (new SocialApiClientResolver)->forPlatform(SocialPlatform::Instagram),
        );

        $this->configureDiscovery();
        $this->assertInstanceOf(
            InstagramSocialApiClient::class,
            (new SocialApiClientResolver)->forPlatform(SocialPlatform::Instagram),
        );
    }

    // -- URL resolver: username form ----------------------------------------

    public function test_username_form_url_resolves_and_yields_username(): void
    {
        $resolver = new VideoUrlResolver;
        $url = 'https://www.instagram.com/creator.bd/reel/CxYz123AbC/?igsh=abc';

        $this->assertSame(['platform' => 'instagram', 'video_id' => 'CxYz123AbC'], $resolver->resolveVideo($url));
        $this->assertSame('creator.bd', $resolver->instagramUsername($url));
        $this->assertNull($resolver->instagramUsername('https://www.instagram.com/reel/CxYz123AbC/'));
        $this->assertNull($resolver->instagramUsername('https://www.instagram.com/explore/reel/CxYz123AbC/'));
    }

    // -- Refresh service wiring ---------------------------------------------

    public function test_refresh_records_instagram_snapshot_without_creator_connection(): void
    {
        $this->configureDiscovery();
        $this->fakeDiscoveryMedia([
            ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 42137],
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [, , $deal] = $this->postedDeal('https://www.instagram.com/creator.bd/reel/CxYz123AbC/');
        // No SocialAccount for the creator: Business Discovery needs none.
        $this->assertDatabaseCount('social_accounts', 0);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'instagram' => new InstagramBusinessDiscoveryClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 42137,
            'total_video_views' => null,
            'source' => 'api',
        ]);
    }

    public function test_refresh_uses_connected_account_username_for_bare_reel_link(): void
    {
        $this->configureDiscovery();
        $this->fakeDiscoveryMedia([
            ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 777],
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [, $creator, $deal] = $this->postedDeal('https://www.instagram.com/reel/CxYz123AbC/');
        SocialAccount::create([
            'user_id' => $creator->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'creator-token',
            'metadata' => ['instagram_username' => 'creator.bd'],
            'token_expires_at' => now()->addDays(60),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'instagram' => new InstagramBusinessDiscoveryClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 777,
            'source' => 'api',
        ]);
    }

    public function test_refresh_skips_personal_account_without_recording(): void
    {
        $this->configureDiscovery();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => '(#100) Invalid parameter', 'type' => 'OAuthException', 'code' => 100],
            ], 400),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $this->postedDeal('https://www.instagram.com/personal.user/reel/CxYz123AbC/');

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'instagram' => new InstagramBusinessDiscoveryClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    // -- helpers (same shape as YouTubeTikTokViewFetchTest) ------------------

    private function refreshService(SocialApiClientResolver $resolver): ClippingViewRefreshService
    {
        return new ClippingViewRefreshService($resolver, app(ClippingDealService::class));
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

    /** A posted deal (window started 2026-12-06 10:00) with the given post link. */
    private function postedDeal(string $postUrl): array
    {
        $deal = $this->fundedDeal();
        $brand = $deal->brand;
        $creator = User::findOrFail($deal->creator_user_id);

        app(ClippingDealService::class)->submitPostLink(
            $deal,
            $postUrl,
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        return [$brand, $creator, $deal->fresh()];
    }
}
