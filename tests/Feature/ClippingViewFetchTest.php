<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\SandboxSocialApiClient;
use App\Domain\Social\SocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Facebook view fetch (DESIGN.md §8.6–§8.8): submitPostLink resolves the
 * pasted link into post_platform + external_video_id; the refresh service
 * records sandbox snapshots for posted in-window deals and records
 * nothing on null / no-account / out-of-window; the Meta client maps
 * access errors to null and sends the expected request shape.
 */
class ClippingViewFetchTest extends TestCase
{
    use RefreshDatabase;

    // -- submitPostLink ----------------------------------------------------

    public function test_submit_post_link_stores_resolved_platform_and_video_id(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://www.facebook.com/reel/123456789012345/',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('facebook', $clipping->post_platform);
        $this->assertSame('123456789012345', $clipping->external_video_id);
        $this->assertSame('https://www.facebook.com/reel/123456789012345/', $clipping->post_url);
    }

    public function test_submit_post_link_leaves_platform_and_video_id_null_for_unresolvable_url(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://example.com/post/1',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertNull($clipping->post_platform);
        $this->assertNull($clipping->external_video_id);
        $this->assertSame('https://example.com/post/1', $clipping->post_url);
    }

    public function test_submit_post_link_leaves_platform_and_video_id_null_when_short_link_redirect_fails(): void
    {
        // G6: short links are followed server-side now; when the
        // redirect cannot be followed the columns stay NULL exactly
        // as before (see FacebookShortLinkResolverTest for the
        // resolving cases). Faked — no real HTTP in tests.
        Http::fake(['fb.watch/*' => Http::response('gone', 404)]);

        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://fb.watch/abc123XYZ/',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertNull($clipping->post_platform);
        $this->assertNull($clipping->external_video_id);
    }

    // -- refresh service ---------------------------------------------------

    public function test_refresh_records_sandbox_snapshot_for_posted_in_window_deal(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SandboxSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $sandbox = new SandboxSocialApiClient;
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 1_000 + (crc32('123456789012345') % 50_000),
            'total_video_views' => $sandbox->fetchTotalVideoViews($this->accountWithToken('tok'), '123456789012345'),
            'source' => 'api',
        ]);
    }

    public function test_refresh_records_nothing_without_a_connected_account(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        // No SocialAccount for the creator.

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SandboxSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_records_nothing_when_the_client_returns_null(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $nullClient = new class implements SocialApiClient
        {
            public function totalsFor(SocialAccount $account): array
            {
                return ['followers' => 0, 'views_prev_30d' => 0, 'avg_view' => 0, 'engagement_rate' => 0.0];
            }

            public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
            {
                return null;
            }

            public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
            {
                return null;
            }

            public function videoExists(?SocialAccount $account, string $videoId): ?bool
            {
                return null;
            }
        };

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService($nullClient)->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_skips_deals_outside_the_window(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        // Window ended 2027-01-05 10:00; refresh the day after records nothing.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $result = $this->refreshService(new SandboxSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 0, 'recorded' => 0, 'skipped' => 0], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_skips_unresolvable_post_links(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://example.com/post/1');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SandboxSocialApiClient)->refreshDue();

        $this->assertSame(['checked' => 0, 'recorded' => 0, 'skipped' => 0], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_command_runs_and_reports_counts(): void
    {
        config(['trendstar.social.sandbox' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $this->artisan('trendstar:refresh-clipping-views')
            ->expectsOutput('Clipping views: 1 checked, 1 recorded, 0 skipped.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('clipping_view_snapshots', 1);
    }

    // -- Meta client -------------------------------------------------------

    public function test_meta_client_requests_views_for_the_video_with_the_page_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '123456789012345', 'views' => 42137, 'post_views' => 40000], 200),
        ]);

        $account = $this->accountWithToken('page-token-abc');
        $views = (new MetaGraphSocialApiClient)->fetchVideoViews($account, '123456789012345');

        $this->assertSame(42137, $views);
        Http::assertSent(function ($request) {
            // url() carries the query string in this Laravel version, so
            // match the endpoint prefix and check the query via data().
            return str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/123456789012345')
                && $request->data()['fields'] === 'views,post_views'
                && $request->data()['access_token'] === 'page-token-abc';
        });
    }

    public function test_meta_client_falls_back_to_post_views_when_views_is_absent(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '123456789012345', 'post_views' => 9876], 200),
        ]);

        $this->assertSame(9876, (new MetaGraphSocialApiClient)->fetchVideoViews($this->accountWithToken('tok'), '123456789012345'));
    }

    #[DataProvider('metaErrorProvider')]
    public function test_meta_client_maps_access_errors_to_null(array $body, int $status): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response($body, $status),
        ]);

        $this->assertNull((new MetaGraphSocialApiClient)->fetchVideoViews($this->accountWithToken('tok'), '123456789012345'));
    }

    public static function metaErrorProvider(): array
    {
        return [
            'unsupported get request (100/33)' => [[
                'error' => ['message' => 'Unsupported get request. Object with ID does not exist.', 'type' => 'GraphMethodException', 'code' => 100, 'error_subcode' => 33],
            ], 400],
            'permissions error (200)' => [[
                'error' => ['message' => 'Permissions error', 'type' => 'OAuthException', 'code' => 200],
            ], 403],
            'permission denied (10)' => [[
                'error' => ['message' => 'Permission denied', 'type' => 'OAuthException', 'code' => 10],
            ], 403],
            'token expired (190)' => [[
                'error' => ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190],
            ], 400],
            'server error' => [[], 500],
        ];
    }

    public function test_meta_client_returns_null_without_a_token_or_for_an_empty_id(): void
    {
        $account = SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'platform' => SocialPlatform::Facebook,
            'status' => 'connected',
            'access_token' => null,
        ]);

        $this->assertNull((new MetaGraphSocialApiClient)->fetchVideoViews($account, '123456789012345'));
        $this->assertNull((new MetaGraphSocialApiClient)->fetchVideoViews($this->accountWithToken('tok'), ''));
    }

    public function test_meta_client_totals_for_still_throws(): void
    {
        $this->expectExceptionMessage('Live social API clients are not implemented yet.');
        (new MetaGraphSocialApiClient)->totalsFor($this->accountWithToken('tok'));
    }

    public function test_provider_binds_meta_client_only_when_meta_app_is_configured(): void
    {
        config(['trendstar.social.sandbox' => false]);
        config(['services.meta.client_id' => 'app-id', 'services.meta.client_secret' => 'app-secret']);

        $this->assertInstanceOf(MetaGraphSocialApiClient::class, app(SocialApiClient::class));

        config(['services.meta.client_id' => null, 'services.meta.client_secret' => null]);
        $this->expectExceptionMessage('Live social API clients are not implemented yet.');
        app(SocialApiClient::class);
    }

    // -- helpers -----------------------------------------------------------

    private function refreshService(SocialApiClient $client): ClippingViewRefreshService
    {
        // These tests only refresh facebook deals; the resolver override
        // pins the facebook platform to the given client (WS-1).
        return new ClippingViewRefreshService(
            new SocialApiClientResolver(['facebook' => $client]),
            app(ClippingDealService::class),
        );
    }

    private function connectAccount(User $creator, SocialPlatform $platform): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => $creator->id,
            'platform' => $platform,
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

    /** A funded clipping deal, ready for submitPostLink. */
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
