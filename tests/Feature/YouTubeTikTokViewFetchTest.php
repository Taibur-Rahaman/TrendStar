<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Social\InstagramSocialApiClient;
use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\SandboxSocialApiClient;
use App\Domain\Social\SocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Domain\Social\TikTokDisplayApiClient;
use App\Domain\Social\YoutubeApiClient;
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
 * WS-1: YouTube + TikTok view fetchers + dual-figure storage.
 *
 * - submitPostLink already resolves YT/TikTok links (resolver rows are
 *   extended in VideoUrlResolverTest); here the stored platform + video
 *   ID are asserted for each YT/TikTok URL form.
 * - YoutubeApiClient: Data API v3 videos.list part=statistics → viewCount,
 *   API-key auth only, no creator account needed. fetchTotalVideoViews
 *   is always null — YouTube exposes no second figure.
 * - TikTokDisplayApiClient: Display API video/query → view_count, with
 *   the creator's user access token. Creator-connected accounts ONLY:
 *   TikTok has no public URL → views endpoint; anything else errors
 *   and maps to null (no scraping, no third-party vendor).
 * - Meta fetchTotalVideoViews: video_insights metric=total_video_views.
 * - Refresh service (now resolver-based): YouTube records WITHOUT a
 *   connected account (API-key path); TikTok/Facebook need one; an
 *   unconfigured platform (resolver returns null) skips silently.
 * - Dual-figure storage: snapshots record total_video_views (migration
 *   103) alongside views_total. ClippingEarnings math is untouched.
 */
class YouTubeTikTokViewFetchTest extends TestCase
{
    use RefreshDatabase;

    // -- submitPostLink stores YT/TikTok platform + video ID --------------

    public function test_submit_post_link_stores_youtube_watch_id(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('youtube', $clipping->post_platform);
        $this->assertSame('dQw4w9WgXcQ', $clipping->external_video_id);
    }

    public function test_submit_post_link_stores_youtube_short_link_id(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://youtu.be/dQw4w9WgXcQ',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('youtube', $clipping->post_platform);
        $this->assertSame('dQw4w9WgXcQ', $clipping->external_video_id);
    }

    public function test_submit_post_link_stores_youtube_shorts_id(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://www.youtube.com/shorts/dQw4w9WgXcQ',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('youtube', $clipping->post_platform);
        $this->assertSame('dQw4w9WgXcQ', $clipping->external_video_id);
    }

    public function test_submit_post_link_stores_tiktok_video_id(): void
    {
        $deal = $this->fundedDeal();

        $clipping = app(ClippingDealService::class)->submitPostLink(
            $deal,
            'https://www.tiktok.com/@someuser/video/7234567890123456789',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        $this->assertSame('tiktok', $clipping->post_platform);
        $this->assertSame('7234567890123456789', $clipping->external_video_id);
    }

    // -- YouTube client ----------------------------------------------------

    public function test_youtube_client_requests_statistics_with_the_api_key_and_returns_view_count(): void
    {
        config(['services.youtube.api_key' => 'yt-key-123']);
        Http::fake([
            'googleapis.com/*' => Http::response(['items' => [['id' => 'dQw4w9WgXcQ', 'statistics' => ['viewCount' => '42137']]]], 200),
        ]);

        // No connected account at all: API-key auth needs none.
        $views = (new YoutubeApiClient)->fetchVideoViews(null, 'dQw4w9WgXcQ');

        $this->assertSame(42137, $views);
        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/videos')
                && $request->data()['part'] === 'statistics'
                && $request->data()['id'] === 'dQw4w9WgXcQ'
                && $request->data()['key'] === 'yt-key-123';
        });
    }

    public function test_youtube_client_returns_null_on_error_empty_items_or_missing_key(): void
    {
        config(['services.youtube.api_key' => 'yt-key-123']);

        Http::fake(['googleapis.com/*' => Http::response(['error' => ['code' => 403, 'message' => 'quota exceeded']], 403)]);
        $this->assertNull((new YoutubeApiClient)->fetchVideoViews(null, 'dQw4w9WgXcQ'));

        Http::fake(['googleapis.com/*' => Http::response(['items' => []], 200)]);
        $this->assertNull((new YoutubeApiClient)->fetchVideoViews(null, 'dQw4w9WgXcQ'));

        config(['services.youtube.api_key' => null]);
        Http::fake(['googleapis.com/*' => Http::response(['items' => [['statistics' => ['viewCount' => '1']]]], 200)]);
        $this->assertNull((new YoutubeApiClient)->fetchVideoViews(null, 'dQw4w9WgXcQ'));
        $this->assertNull((new YoutubeApiClient)->fetchVideoViews(null, ''));
    }

    public function test_youtube_client_has_no_second_figure_and_totals_for_throws(): void
    {
        config(['services.youtube.api_key' => 'yt-key-123']);

        $this->assertNull((new YoutubeApiClient)->fetchTotalVideoViews(null, 'dQw4w9WgXcQ'));

        $this->expectExceptionMessage('Live social API clients are not implemented yet.');
        (new YoutubeApiClient)->totalsFor($this->accountWithToken('tok', SocialPlatform::Youtube));
    }

    // -- TikTok client -----------------------------------------------------

    public function test_tiktok_client_posts_video_query_with_the_user_token_and_returns_view_count(): void
    {
        Http::fake([
            'open.tiktokapis.com/*' => Http::response(['data' => ['videos' => [['id' => '7234567890123456789', 'view_count' => 9876]]]], 200),
        ]);

        $account = $this->accountWithToken('tiktok-user-token', SocialPlatform::Tiktok);
        $views = (new TikTokDisplayApiClient)->fetchVideoViews($account, '7234567890123456789');

        $this->assertSame(9876, $views);
        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://open.tiktokapis.com/v2/video/query/')
                && str_contains($request->url(), 'fields=id,view_count')
                && $request->hasHeader('Authorization', 'Bearer tiktok-user-token')
                && $request->data()['filters']['video_ids'] === ['7234567890123456789'];
        });
    }

    public function test_tiktok_client_returns_null_on_error_empty_videos_or_missing_token(): void
    {
        // 401: expired/invalid user token.
        Http::fake(['open.tiktokapis.com/*' => Http::response(['error' => ['code' => 'access_token_invalid', 'message' => 'token invalid']], 401)]);
        $this->assertNull((new TikTokDisplayApiClient)->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Tiktok), '7234567890123456789'));

        // 403: video not owned by the authorized creator — the honest
        // limit of the Display API (no public URL → views endpoint).
        Http::fake(['open.tiktokapis.com/*' => Http::response(['error' => ['code' => 'forbidden', 'message' => 'forbidden']], 403)]);
        $this->assertNull((new TikTokDisplayApiClient)->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Tiktok), '7234567890123456789'));

        // No videos returned.
        Http::fake(['open.tiktokapis.com/*' => Http::response(['data' => ['videos' => []]], 200)]);
        $this->assertNull((new TikTokDisplayApiClient)->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Tiktok), '7234567890123456789'));

        // No account / no token / non-numeric ID: no call is made.
        $this->assertNull((new TikTokDisplayApiClient)->fetchVideoViews(null, '7234567890123456789'));
        $this->assertNull((new TikTokDisplayApiClient)->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Tiktok), 'not-a-numeric-id'));
    }

    public function test_tiktok_client_has_no_second_figure_and_totals_for_throws(): void
    {
        $this->assertNull((new TikTokDisplayApiClient)->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Tiktok), '7234567890123456789'));

        $this->expectExceptionMessage('Live social API clients are not implemented yet.');
        (new TikTokDisplayApiClient)->totalsFor($this->accountWithToken('tok', SocialPlatform::Tiktok));
    }

    // -- Meta second figure --------------------------------------------------

    public function test_meta_client_fetches_total_video_views_from_video_insights(): void
    {
        Http::fake([
            // Insights pattern first: the generic graph pattern below
            // would also match the insights URL. The trailing `*` is
            // required: Str::is anchors the pattern, and the request
            // URL carries ?metric=…&access_token=… after /video_insights.
            'graph.facebook.com/*/video_insights*' => Http::response(['data' => [['name' => 'total_video_views', 'period' => 'lifetime', 'values' => [['value' => 38210]]]]], 200),
            'graph.facebook.com/*' => Http::response(['id' => '123456789012345', 'views' => 42137], 200),
        ]);

        $account = $this->accountWithToken('page-token-abc', SocialPlatform::Facebook);

        $this->assertSame(38210, (new MetaGraphSocialApiClient)->fetchTotalVideoViews($account, '123456789012345'));
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/video_insights')
                && $request->data()['metric'] === 'total_video_views'
                && $request->data()['access_token'] === 'page-token-abc';
        });
    }

    public function test_meta_client_maps_insights_errors_and_empty_data_to_null(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Permissions error', 'type' => 'OAuthException', 'code' => 200]], 403)]);
        $this->assertNull((new MetaGraphSocialApiClient)->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Facebook), '123456789012345'));

        Http::fake(['graph.facebook.com/*' => Http::response(['data' => []], 200)]);
        $this->assertNull((new MetaGraphSocialApiClient)->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Facebook), '123456789012345'));

        $this->assertNull((new MetaGraphSocialApiClient)->fetchTotalVideoViews(null, '123456789012345'));
    }

    // -- Sandbox determinism (both figures) ----------------------------------

    public function test_sandbox_client_returns_deterministic_views_and_second_figure(): void
    {
        $client = new SandboxSocialApiClient;

        $views = $client->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ');
        $total = $client->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ');

        $this->assertSame(1_000 + (crc32('dQw4w9WgXcQ') % 50_000), $views);
        $this->assertSame($views, $client->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ'));
        $this->assertSame($total, $client->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ'));
        // The ≥3s-plays figure is a subset of the public figure.
        $this->assertNotNull($total);
        $this->assertLessThanOrEqual($views, $total);
        $this->assertGreaterThan(0, $total);
        $this->assertNull($client->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), ''));
        $this->assertNull($client->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), ''));
    }

    // -- Resolver ------------------------------------------------------------

    public function test_resolver_returns_sandbox_client_for_every_platform_when_sandbox_is_on(): void
    {
        config(['trendstar.social.sandbox' => true]);

        foreach (SocialPlatform::cases() as $platform) {
            $this->assertInstanceOf(SandboxSocialApiClient::class, (new SocialApiClientResolver)->forPlatform($platform));
        }
    }

    public function test_resolver_gates_each_live_client_on_its_own_config(): void
    {
        config(['trendstar.social.sandbox' => false]);
        config(['services.meta.client_id' => null, 'services.meta.client_secret' => null]);
        config(['services.youtube.api_key' => null]);

        $resolver = new SocialApiClientResolver;
        $this->assertNull($resolver->forPlatform(SocialPlatform::Facebook));
        // Instagram's composite needs no project-level config
        // (creator-connected insights use the creator's own token,
        // PLAN.md §5.3b) and no-ops dormant without one.
        $this->assertInstanceOf(InstagramSocialApiClient::class, $resolver->forPlatform(SocialPlatform::Instagram));
        $this->assertNull($resolver->forPlatform(SocialPlatform::Youtube));
        // TikTok needs no project-level config (creator token only).
        $this->assertInstanceOf(TikTokDisplayApiClient::class, $resolver->forPlatform(SocialPlatform::Tiktok));

        config(['services.meta.client_id' => 'app-id', 'services.meta.client_secret' => 'app-secret']);
        config(['services.youtube.api_key' => 'yt-key-123']);
        $this->assertInstanceOf(MetaGraphSocialApiClient::class, $resolver->forPlatform(SocialPlatform::Facebook));
        $this->assertInstanceOf(InstagramSocialApiClient::class, $resolver->forPlatform(SocialPlatform::Instagram));
        $this->assertInstanceOf(YoutubeApiClient::class, $resolver->forPlatform(SocialPlatform::Youtube));
    }

    // -- Refresh service (resolver-based, dual-figure) -----------------------

    public function test_refresh_records_youtube_snapshot_without_a_connected_account(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        // No SocialAccount for the creator: YouTube is API-key auth.

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'youtube' => new SandboxSocialApiClient,
        ]))->refreshDue();

        $sandbox = new SandboxSocialApiClient;
        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => $sandbox->fetchVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ'),
            'total_video_views' => $sandbox->fetchTotalVideoViews($this->accountWithToken('tok', SocialPlatform::Youtube), 'dQw4w9WgXcQ'),
            'source' => 'api',
        ]);
    }

    public function test_refresh_records_tiktok_snapshot_with_a_connected_account(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.tiktok.com/@someuser/video/7234567890123456789');
        $this->connectAccount($creator, SocialPlatform::Tiktok);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'tiktok' => new SandboxSocialApiClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 1_000 + (crc32('7234567890123456789') % 50_000),
            'source' => 'api',
        ]);
    }

    public function test_refresh_records_nothing_for_tiktok_without_a_connected_account(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.tiktok.com/@someuser/video/7234567890123456789');
        // No SocialAccount: TikTok needs the creator's user token.

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'tiktok' => new SandboxSocialApiClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_skips_a_deal_whose_platform_client_is_not_configured(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'facebook' => null,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_records_both_figures_for_a_meta_deal(): void
    {
        Http::fake([
            'graph.facebook.com/*/video_insights*' => Http::response(['data' => [['name' => 'total_video_views', 'values' => [['value' => 38210]]]]], 200),
            'graph.facebook.com/*' => Http::response(['id' => '123456789012345', 'views' => 42137], 200),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'facebook' => new MetaGraphSocialApiClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 42137,
            'total_video_views' => 38210,
            'source' => 'api',
        ]);
    }

    public function test_refresh_records_views_with_null_second_figure_when_insights_are_unavailable(): void
    {
        Http::fake([
            'graph.facebook.com/*/video_insights*' => Http::response(['error' => ['message' => 'Permissions error', 'type' => 'OAuthException', 'code' => 200]], 403),
            'graph.facebook.com/*' => Http::response(['id' => '123456789012345', 'views' => 42137], 200),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = $this->refreshService(new SocialApiClientResolver([
            'facebook' => new MetaGraphSocialApiClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 42137,
            'total_video_views' => null,
            'source' => 'api',
        ]);
    }

    public function test_refresh_records_nothing_when_the_client_returns_null(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $this->connectAccount($creator, SocialPlatform::Youtube);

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
        $result = $this->refreshService(new SocialApiClientResolver([
            'youtube' => $nullClient,
        ]))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
    }

    public function test_refresh_command_records_youtube_deal_without_an_account_in_sandbox(): void
    {
        config(['trendstar.social.sandbox' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://youtu.be/dQw4w9WgXcQ');
        // No SocialAccount: sandbox YouTube path needs none either.

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $this->artisan('trendstar:refresh-clipping-views')
            ->expectsOutput('Clipping views: 1 checked, 1 recorded, 0 skipped.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('clipping_view_snapshots', 1);
    }

    // -- helpers -----------------------------------------------------------

    private function refreshService(SocialApiClientResolver $resolver): ClippingViewRefreshService
    {
        return new ClippingViewRefreshService($resolver, app(ClippingDealService::class));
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

    private function accountWithToken(string $token, SocialPlatform $platform = SocialPlatform::Facebook): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'platform' => $platform,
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
