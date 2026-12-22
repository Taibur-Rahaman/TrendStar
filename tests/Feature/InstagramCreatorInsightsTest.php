<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingHoldCheckService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Social\InstagramCreatorInsightsClient;
use App\Domain\Social\InstagramSocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PLAN.md §5.3b: creator-connected Instagram insights.
 *
 * A creator who connected their IG Professional account via WS-2 OAuth
 * has their own Reel views read from
 * `/{ig-media-id}/insights?metric=views` (media ID resolved from the
 * submitted permalink via the connected account's media list). The
 * composite InstagramSocialApiClient prefers this route and falls back
 * to Business Discovery (§5.3a), then to the pre-§5.3 Meta fallback.
 * All HTTP is faked — no live Meta calls.
 */
class InstagramCreatorInsightsTest extends TestCase
{
    use RefreshDatabase;

    private const IG_USER_ID = '17841400008460099';

    private const MEDIA_ID = '17900000000000001';

    private function connectedAccount(?User $creator = null): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => ($creator ?? User::factory()->create())->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'provider_account_id' => self::IG_USER_ID,
            'page_id' => '1234567890',
            'page_name' => 'Creator Page',
            'access_token' => 'creator-page-token',
            'metadata' => ['instagram_username' => 'creator.bd'],
            'connected_at' => now(),
            'token_expires_at' => now()->addDays(60),
        ]);
    }

    private function configureDiscovery(): void
    {
        config([
            'services.meta.instagram_business_account_id' => '17841400008460056',
            'services.meta.instagram_access_token' => 'trendstar-ig-token',
        ]);
    }

    private function clearInstagramConfig(): void
    {
        config([
            'trendstar.social.sandbox' => false,
            'services.meta.client_id' => null,
            'services.meta.client_secret' => null,
            'services.meta.instagram_business_account_id' => null,
            'services.meta.instagram_access_token' => null,
        ]);
    }

    /**
     * Fake the creator media list + insights reads. $media is the
     * media-list payload rows; $insights is the full insights body.
     */
    private function fakeCreatorReads(array $media, array $insights): void
    {
        Http::fake(function (Request $request) use ($media, $insights) {
            if (str_contains($request->url(), '/'.self::IG_USER_ID.'/media')) {
                return Http::response(['data' => $media], 200);
            }

            if (str_contains($request->url(), '/insights')) {
                return Http::response($insights, 200);
            }

            return Http::response(['error' => ['code' => 404, 'message' => 'unexpected url']], 404);
        });
    }

    private function insightsBody(int $views): array
    {
        return ['data' => [[
            'name' => 'views',
            'period' => 'lifetime',
            'values' => [['value' => $views]],
            'title' => 'Views',
            'id' => self::MEDIA_ID.'/insights/views/lifetime',
        ]]];
    }

    // -- Creator client: success / not found / unsupported / dormant -----

    public function test_permalink_match_resolves_media_id_and_reads_views_insight(): void
    {
        $account = $this->connectedAccount();
        $this->fakeCreatorReads([
            ['id' => '111', 'permalink' => 'https://www.instagram.com/reel/OtherCode99/', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
            ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
        ], $this->insightsBody(42137));

        $client = new InstagramCreatorInsightsClient;
        $this->assertSame(
            ['status' => 'ok', 'views' => 42137],
            $client->fetchReelViews($account, 'CxYz123AbC'),
        );
        // Single figure only — no second figure is faked.
        $this->assertNull($client->fetchTotalVideoViews($account, 'CxYz123AbC'));

        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/'.self::IG_USER_ID.'/media')
                && str_contains($request->data()['fields'], 'permalink')
                && $request->data()['access_token'] === 'creator-page-token';
        });
        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://graph.facebook.com/v27.0/'.self::MEDIA_ID.'/insights')
                && $request->data()['metric'] === 'views'
                && $request->data()['access_token'] === 'creator-page-token';
        });
    }

    public function test_username_prefixed_permalink_and_total_value_insight_shape(): void
    {
        $account = $this->connectedAccount();
        $this->fakeCreatorReads([
            ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/creator.bd/reel/CxYz123AbC/', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
        ], ['data' => [['name' => 'views', 'period' => 'lifetime', 'total_value' => ['value' => 900]]]]);

        $client = new InstagramCreatorInsightsClient;
        $this->assertSame(900, $client->fetchVideoViews($account, 'CxYz123AbC'));
        // Existence needs only the media-list match.
        $this->assertTrue($client->videoExists($account, 'CxYz123AbC'));
    }

    public function test_no_permalink_match_is_not_found_and_insights_not_called(): void
    {
        $account = $this->connectedAccount();
        $this->fakeCreatorReads([
            ['id' => '111', 'permalink' => 'https://www.instagram.com/reel/OtherCode99/'],
        ], $this->insightsBody(1));

        $client = new InstagramCreatorInsightsClient;
        $this->assertSame(
            ['status' => 'not_found', 'views' => null],
            $client->fetchReelViews($account, 'CxYz123AbC'),
        );
        // Not in the recent-media window proves nothing about deletion.
        $this->assertNull($client->videoExists($account, 'CxYz123AbC'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/insights'));
    }

    public function test_no_connected_account_or_token_is_not_configured_without_http(): void
    {
        Http::fake();
        $client = new InstagramCreatorInsightsClient;

        $this->assertSame('not_configured', $client->fetchReelViews(null, 'CxYz123AbC')['status']);

        $noToken = new SocialAccount([
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'provider_account_id' => self::IG_USER_ID,
        ]);
        $this->assertSame('not_configured', $client->fetchReelViews($noToken, 'CxYz123AbC')['status']);

        $noIgId = new SocialAccount([
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'creator-page-token',
        ]);
        $this->assertSame('not_configured', $client->fetchReelViews($noIgId, 'CxYz123AbC')['status']);

        $disconnected = new SocialAccount([
            'platform' => SocialPlatform::Instagram,
            'status' => 'disconnected',
            'provider_account_id' => self::IG_USER_ID,
            'access_token' => 'creator-page-token',
        ]);
        $this->assertSame('not_configured', $client->fetchReelViews($disconnected, 'CxYz123AbC')['status']);
        $this->assertNull($client->fetchVideoViews(null, 'CxYz123AbC'));
        $this->assertNull($client->videoExists(null, 'CxYz123AbC'));

        Http::assertNothingSent();
    }

    public function test_wrong_platform_account_is_unsupported_without_http(): void
    {
        Http::fake();
        $facebook = new SocialAccount([
            'platform' => SocialPlatform::Facebook,
            'status' => 'connected',
            'provider_account_id' => '1234567890',
            'access_token' => 'page-token',
        ]);

        $this->assertSame(
            'unsupported',
            (new InstagramCreatorInsightsClient)->fetchReelViews($facebook, 'CxYz123AbC')['status'],
        );
        Http::assertNothingSent();
    }

    public function test_personal_account_media_error_100_is_clean_unsupported(): void
    {
        $account = $this->connectedAccount();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => '(#100) Invalid parameter', 'type' => 'OAuthException', 'code' => 100],
            ], 400),
        ]);

        $client = new InstagramCreatorInsightsClient;
        $this->assertSame(
            ['status' => 'unsupported', 'views' => null],
            $client->fetchReelViews($account, 'CxYz123AbC'),
        );
        $this->assertNull($client->videoExists($account, 'CxYz123AbC'));
        // Unsupported is not a dead token: the connection stays as-is.
        $this->assertSame('connected', $account->fresh()->status);
    }

    public function test_insights_without_views_figure_is_unsupported_never_zero(): void
    {
        $account = $this->connectedAccount();
        $this->fakeCreatorReads([
            ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/p/CxYz123AbC/', 'media_type' => 'IMAGE'],
        ], ['data' => [['name' => 'reach', 'period' => 'lifetime', 'values' => [['value' => 50]]]]]);

        $this->assertSame(
            ['status' => 'unsupported', 'views' => null],
            (new InstagramCreatorInsightsClient)->fetchReelViews($account, 'CxYz123AbC'),
        );
    }

    public function test_error_190_marks_account_disconnected_with_reconnect_state(): void
    {
        $account = $this->connectedAccount();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Session expired', 'type' => 'OAuthException', 'code' => 190],
            ], 400),
        ]);

        $client = new InstagramCreatorInsightsClient;
        $this->assertSame('error', $client->fetchReelViews($account, 'CxYz123AbC')['status']);
        $this->assertNull($client->videoExists($account, 'CxYz123AbC'));

        $account->refresh();
        $this->assertSame('disconnected', $account->status);
        $this->assertNull($account->access_token);
        $this->assertSame('190', $account->last_error_code);
        $this->assertTrue($account->needsReconnect());
    }

    public function test_insights_error_190_also_marks_disconnected(): void
    {
        $account = $this->connectedAccount();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/media')) {
                return Http::response(['data' => [
                    ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/'],
                ]], 200);
            }

            return Http::response([
                'error' => ['message' => 'Session expired', 'type' => 'OAuthException', 'code' => 190],
            ], 400);
        });

        $this->assertSame(
            'error',
            (new InstagramCreatorInsightsClient)->fetchReelViews($account, 'CxYz123AbC')['status'],
        );
        $this->assertSame('disconnected', $account->fresh()->status);
        $this->assertTrue($account->fresh()->needsReconnect());
    }

    public function test_other_api_error_is_error_and_account_untouched(): void
    {
        $account = $this->connectedAccount();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Permissions error', 'type' => 'OAuthException', 'code' => 200],
            ], 403),
        ]);

        $this->assertSame(
            'error',
            (new InstagramCreatorInsightsClient)->fetchReelViews($account, 'CxYz123AbC')['status'],
        );
        $account->refresh();
        $this->assertSame('connected', $account->status);
        $this->assertSame('creator-page-token', $account->access_token);
    }

    // -- Composite: preference order + fallbacks ---------------------------

    public function test_composite_prefers_creator_insights_over_business_discovery(): void
    {
        $this->clearInstagramConfig();
        $this->configureDiscovery();
        $account = $this->connectedAccount();

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/'.self::IG_USER_ID.'/media')) {
                return Http::response(['data' => [
                    ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/'],
                ]], 200);
            }
            if (str_contains($request->url(), '/insights')) {
                return Http::response($this->insightsBody(555), 200);
            }
            // Business Discovery would answer a different figure.
            return Http::response(['business_discovery' => [
                'username' => 'creator.bd',
                'media' => ['data' => [
                    ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 999],
                ]],
            ], 'id' => '17841400008460056'], 200);
        });

        $result = (new InstagramSocialApiClient)->fetchReelViews($account, 'CxYz123AbC');

        $this->assertSame(['status' => 'ok', 'views' => 555, 'source' => 'creator_insights'], $result);
        Http::assertNotSent(fn (Request $request) => str_contains(
            (string) ($request->data()['fields'] ?? ''),
            'business_discovery',
        ));
    }

    public function test_composite_falls_back_to_business_discovery_without_connection(): void
    {
        $this->clearInstagramConfig();
        $this->configureDiscovery();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['business_discovery' => [
                'username' => 'creator.bd',
                'media' => ['data' => [
                    ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 999],
                ]],
            ], 'id' => '17841400008460056'], 200),
        ]);

        // Transient account from the username-form post URL (refresh /
        // hold-check wiring): no token, no IG ID — Business Discovery.
        $transient = new SocialAccount(['metadata' => ['instagram_username' => 'creator.bd']]);
        $result = (new InstagramSocialApiClient)->fetchReelViews($transient, 'CxYz123AbC');

        $this->assertSame(['status' => 'ok', 'views' => 999, 'source' => 'business_discovery'], $result);
    }

    public function test_composite_falls_back_to_business_discovery_when_creator_media_not_found(): void
    {
        $this->clearInstagramConfig();
        $this->configureDiscovery();
        $account = $this->connectedAccount();

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/'.self::IG_USER_ID.'/media')) {
                // Reel fell out of the creator's recent-50 window.
                return Http::response(['data' => [
                    ['id' => '111', 'permalink' => 'https://www.instagram.com/reel/OtherCode99/'],
                ]], 200);
            }

            return Http::response(['business_discovery' => [
                'username' => 'creator.bd',
                'media' => ['data' => [
                    ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 999],
                ]],
            ], 'id' => '17841400008460056'], 200);
        });

        $result = (new InstagramSocialApiClient)->fetchReelViews($account, 'CxYz123AbC');

        $this->assertSame(['status' => 'ok', 'views' => 999, 'source' => 'business_discovery'], $result);
        $this->assertSame('connected', $account->fresh()->status);
    }

    public function test_composite_falls_back_to_business_discovery_after_creator_token_dies(): void
    {
        $this->clearInstagramConfig();
        $this->configureDiscovery();
        $account = $this->connectedAccount();

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/'.self::IG_USER_ID.'/media')) {
                return Http::response([
                    'error' => ['message' => 'Session expired', 'type' => 'OAuthException', 'code' => 190],
                ], 400);
            }

            return Http::response(['business_discovery' => [
                'username' => 'creator.bd',
                'media' => ['data' => [
                    ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 999],
                ]],
            ], 'id' => '17841400008460056'], 200);
        });

        $result = (new InstagramSocialApiClient)->fetchReelViews($account, 'CxYz123AbC');

        // The snapshot still records via Business Discovery, and the
        // dead creator token is marked for reconnect.
        $this->assertSame(['status' => 'ok', 'views' => 999, 'source' => 'business_discovery'], $result);
        $this->assertSame('disconnected', $account->fresh()->status);
        $this->assertTrue($account->fresh()->needsReconnect());
    }

    public function test_composite_is_dormant_with_no_connection_no_discovery_no_meta_app(): void
    {
        $this->clearInstagramConfig();
        Http::fake();

        $client = new InstagramSocialApiClient;
        $this->assertSame(
            ['status' => 'not_configured', 'views' => null, 'source' => null],
            $client->fetchReelViews(null, 'CxYz123AbC'),
        );
        $this->assertNull($client->fetchVideoViews(null, 'CxYz123AbC'));
        $this->assertNull($client->videoExists(null, 'CxYz123AbC'));
        $this->assertNull($client->fetchTotalVideoViews(null, 'CxYz123AbC'));
        Http::assertNothingSent();
    }

    public function test_composite_keeps_meta_fallback_only_when_it_is_the_sole_route(): void
    {
        $this->clearInstagramConfig();
        config(['services.meta.client_id' => 'app-id', 'services.meta.client_secret' => 'app-secret']);
        // Token but no IG Professional ID: creator insights unusable,
        // Business Discovery unconfigured — the pre-§5.3 MetaGraph
        // fallback is the sole route, exactly as before.
        $account = new SocialAccount([
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'creator-page-token',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['views' => 321, 'id' => 'CxYz123AbC'], 200),
        ]);

        $result = (new InstagramSocialApiClient)->fetchReelViews($account, 'CxYz123AbC');

        $this->assertSame(['status' => 'ok', 'views' => 321, 'source' => 'meta_graph'], $result);
    }

    // -- Refresh / hold-check wiring (real resolver, composite) ------------

    public function test_refresh_records_creator_insights_snapshot_for_connected_creator(): void
    {
        $this->clearInstagramConfig();
        $this->fakeCreatorReads([
            ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
        ], $this->insightsBody(42137));

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [, $creator, $deal] = $this->postedDeal('https://www.instagram.com/reel/CxYz123AbC/');
        $this->connectedAccount($creator);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = (new ClippingViewRefreshService(
            new SocialApiClientResolver,
            app(ClippingDealService::class),
        ))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 42137,
            'total_video_views' => null,
            'source' => 'api',
        ]);
    }

    public function test_refresh_falls_back_to_business_discovery_without_connection(): void
    {
        $this->clearInstagramConfig();
        $this->configureDiscovery();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['business_discovery' => [
                'username' => 'creator.bd',
                'media' => ['data' => [
                    ['id' => '2', 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'view_count' => 999],
                ]],
            ], 'id' => '17841400008460056'], 200),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [, , $deal] = $this->postedDeal('https://www.instagram.com/creator.bd/reel/CxYz123AbC/');
        $this->assertDatabaseCount('social_accounts', 0);

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = (new ClippingViewRefreshService(
            new SocialApiClientResolver,
            app(ClippingDealService::class),
        ))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 999,
            'source' => 'api',
        ]);
    }

    public function test_refresh_skips_dormant_instagram_without_http(): void
    {
        $this->clearInstagramConfig();
        Http::fake();

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $this->postedDeal('https://www.instagram.com/reel/CxYz123AbC/');

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $result = (new ClippingViewRefreshService(
            new SocialApiClientResolver,
            app(ClippingDealService::class),
        ))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 0, 'skipped' => 1], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 0);
        Http::assertNothingSent();
    }

    public function test_hold_check_flags_view_drop_via_creator_insights(): void
    {
        $this->clearInstagramConfig();
        // 5,000 counted at finalize; creator insights now read 4,000.
        $this->fakeCreatorReads([
            ['id' => self::MEDIA_ID, 'permalink' => 'https://www.instagram.com/reel/CxYz123AbC/', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
        ], $this->insightsBody(4000));

        [, $creator, $deal] = $this->finalizedDeal('https://www.instagram.com/reel/CxYz123AbC/');
        $this->connectedAccount($creator);

        $result = (new ClippingHoldCheckService(new SocialApiClientResolver))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 1, 'skipped' => 0], $result);
        $this->assertTrue((bool) $deal->clippingDeal->fresh()->fake_view_flagged);
        $this->assertNull($deal->clippingDeal->fresh()->video_deleted_at);
    }

    public function test_hold_check_takes_no_action_when_instagram_dormant(): void
    {
        $this->clearInstagramConfig();
        Http::fake();

        [, , $deal] = $this->finalizedDeal('https://www.instagram.com/creator.bd/reel/CxYz123AbC/');

        $result = (new ClippingHoldCheckService(new SocialApiClientResolver))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 1], $result);
        $this->assertFalse((bool) $deal->clippingDeal->fresh()->fake_view_flagged);
        $this->assertNull($deal->clippingDeal->fresh()->video_deleted_at);
        Http::assertNothingSent();
    }

    // -- helpers (same shape as InstagramBusinessDiscoveryTest) ------------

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

    /** A finalized deal: 5,000 views counted, in_hold from 2027-01-06. */
    private function finalizedDeal(string $postUrl): array
    {
        [$brand, $creator, $deal] = $this->postedDeal($postUrl);

        app(ClippingDealService::class)->recordSnapshot(
            $deal->clippingDeal, 5000, 'api', CarbonImmutable::parse('2026-12-11 10:00:00'),
        );

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(5000, (int) $deal->clippingDeal->views_counted);

        return [$brand, $creator, $deal];
    }
}
