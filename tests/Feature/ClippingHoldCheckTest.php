<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingHoldCheckService;
use App\Domain\Deals\PayoutRelease;
use App\Domain\Social\MetaGraphSocialApiClient;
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
 * WS-5A (A3): videoExists() per platform + the daily clipping hold-check.
 * The check is verification-only: it never records snapshots, and a null /
 * unknown answer means no action. Deletion / view-drop only writes the
 * flags the existing release lane already honours.
 */
class ClippingHoldCheckTest extends TestCase
{
    use RefreshDatabase;

    // -- videoExists(): Meta -------------------------------------------------

    public function test_meta_video_exists_returns_true_on_success(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['views' => 5000], 200)]);
        $account = $this->accountWithToken('tok-123');

        $this->assertTrue((new MetaGraphSocialApiClient)->videoExists($account, '123456789012345'));
    }

    public function test_meta_video_exists_returns_false_on_error_100(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['error' => ['code' => 100, 'message' => 'Unsupported get request.']], 400)]);
        $account = $this->accountWithToken('tok-123');

        $this->assertFalse((new MetaGraphSocialApiClient)->videoExists($account, '123456789012345'));
    }

    public function test_meta_video_exists_returns_false_on_error_33(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['error' => ['code' => 33, 'message' => 'Unsupported get request.']], 400)]);
        $account = $this->accountWithToken('tok-123');

        $this->assertFalse((new MetaGraphSocialApiClient)->videoExists($account, '123456789012345'));
    }

    public function test_meta_video_exists_returns_null_and_marks_token_invalid_on_error_190(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token.']], 400)]);
        $account = $this->accountWithToken('tok-123');

        $this->assertNull((new MetaGraphSocialApiClient)->videoExists($account, '123456789012345'));
        // A dead token is unknown, not a deletion — but the account is
        // marked disconnected with a reconnect state, exactly as
        // fetchVideoViews() does.
        $this->assertSame('disconnected', $account->fresh()->status);
        $this->assertSame('190', $account->fresh()->last_error_code);
    }

    public function test_meta_video_exists_returns_null_on_other_errors(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['error' => ['code' => 200, 'message' => 'Permissions error.']], 403)]);
        $account = $this->accountWithToken('tok-123');

        $this->assertNull((new MetaGraphSocialApiClient)->videoExists($account, '123456789012345'));
        $this->assertSame('connected', $account->fresh()->status);
    }

    // -- videoExists(): YouTube ----------------------------------------------

    public function test_youtube_video_exists_returns_false_when_items_are_empty(): void
    {
        config(['services.youtube.api_key' => 'test-key']);

        Http::fake(['https://www.googleapis.com/*' => Http::response(['items' => []], 200)]);
        $this->assertFalse((new YoutubeApiClient)->videoExists(null, 'dQw4w9WgXcQ'));
    }

    public function test_youtube_video_exists_returns_true_when_items_are_present(): void
    {
        config(['services.youtube.api_key' => 'test-key']);

        Http::fake(['https://www.googleapis.com/*' => Http::response(['items' => [['statistics' => ['viewCount' => '4000']]]], 200)]);
        $this->assertTrue((new YoutubeApiClient)->videoExists(null, 'dQw4w9WgXcQ'));
    }

    public function test_youtube_video_exists_returns_null_on_api_error(): void
    {
        config(['services.youtube.api_key' => 'test-key']);

        Http::fake(['https://www.googleapis.com/*' => Http::response(['error' => ['code' => 403]], 403)]);
        $this->assertNull((new YoutubeApiClient)->videoExists(null, 'dQw4w9WgXcQ'));
    }

    // -- videoExists(): TikTok -----------------------------------------------

    public function test_tiktok_video_exists_returns_true_when_the_video_is_returned(): void
    {
        Http::fake(['https://open.tiktokapis.com/*' => Http::response(['data' => ['videos' => [['id' => '7234567890123456789', 'view_count' => 4000]]], 'error' => ['code' => 'ok']], 200)]);
        $account = $this->accountWithToken('tok-123', SocialPlatform::Tiktok);

        $this->assertTrue((new TikTokDisplayApiClient)->videoExists($account, '7234567890123456789'));
    }

    public function test_tiktok_video_exists_returns_false_when_the_video_is_absent_from_a_success_response(): void
    {
        // Success that omits the requested video: video/query only returns
        // videos belonging to the authorized user, so the video is gone
        // from that user's library.
        Http::fake(['https://open.tiktokapis.com/*' => Http::response(['data' => ['videos' => []], 'error' => ['code' => 'ok']], 200)]);
        $account = $this->accountWithToken('tok-123', SocialPlatform::Tiktok);
        $this->assertFalse((new TikTokDisplayApiClient)->videoExists($account, '7234567890123456789'));
    }

    public function test_tiktok_video_exists_returns_false_on_the_not_found_error_code(): void
    {
        Http::fake(['https://open.tiktokapis.com/*' => Http::response(['error' => ['code' => 'video_not_exist', 'message' => 'video not exist', 'log_id' => 'x']], 400)]);
        $account = $this->accountWithToken('tok-123', SocialPlatform::Tiktok);
        $this->assertFalse((new TikTokDisplayApiClient)->videoExists($account, '7234567890123456789'));
    }

    public function test_tiktok_video_exists_returns_null_on_other_errors(): void
    {
        Http::fake(['https://open.tiktokapis.com/*' => Http::response(['error' => ['code' => 'access_token_invalid', 'message' => 'token invalid', 'log_id' => 'x']], 401)]);
        $account = $this->accountWithToken('tok-123', SocialPlatform::Tiktok);

        $this->assertNull((new TikTokDisplayApiClient)->videoExists($account, '7234567890123456789'));
    }

    // -- hold-check service ---------------------------------------------------

    public function test_hold_check_sets_video_deleted_at_when_the_meta_video_is_gone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        Http::fake(['https://graph.facebook.com/*' => Http::response(['error' => ['code' => 100, 'message' => 'Unsupported get request.']], 400)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 1, 'flagged' => 0, 'skipped' => 0], $result);
        $clipping = $deal->clippingDeal->fresh();
        $this->assertNotNull($clipping->video_deleted_at);
        $this->assertFalse($clipping->fake_view_flagged);
        // Verification-only: no snapshot was recorded.
        $this->assertDatabaseCount('clipping_view_snapshots', 1);
        // Release is now blocked by the existing isBlocked logic.
        $this->assertTrue(PayoutRelease::isBlocked($deal->fresh()));
    }

    public function test_hold_check_flags_when_fresh_views_drop_below_counted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        // Video exists, but only 3,000 live views against 5,000 counted.
        Http::fake(['https://graph.facebook.com/*' => Http::response(['views' => 3000], 200)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 1, 'skipped' => 0], $result);
        $clipping = $deal->clippingDeal->fresh();
        $this->assertTrue($clipping->fake_view_flagged);
        $this->assertNull($clipping->video_deleted_at);
        $this->assertDatabaseCount('clipping_view_snapshots', 1);
        $this->assertTrue(PayoutRelease::isBlocked($deal->fresh()));
    }

    public function test_hold_check_takes_no_action_when_views_are_at_or_above_counted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        Http::fake(['https://graph.facebook.com/*' => Http::response(['views' => 5200], 200)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 0], $result);
        $this->assertFalse($deal->clippingDeal->fresh()->fake_view_flagged);
        $this->assertNull($deal->clippingDeal->fresh()->video_deleted_at);
    }

    public function test_hold_check_takes_no_action_when_existence_is_unknown(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        Http::fake(['https://graph.facebook.com/*' => Http::response(null, 500)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 1], $result);
        $this->assertFalse($deal->clippingDeal->fresh()->fake_view_flagged);
        $this->assertNull($deal->clippingDeal->fresh()->video_deleted_at);
    }

    public function test_hold_check_skips_unconfigured_platforms_and_missing_accounts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');

        // Unconfigured platform: resolver returns null.
        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => null]))->checkDue();
        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 1], $result);

        // Configured client but no connected account for the creator.
        $result = $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();
        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 0, 'skipped' => 1], $result);

        $this->assertFalse($deal->clippingDeal->fresh()->fake_view_flagged);
        $this->assertNull($deal->clippingDeal->fresh()->video_deleted_at);
    }

    public function test_hold_check_needs_no_account_for_youtube(): void
    {
        config(['services.youtube.api_key' => 'test-key']);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        // No connected account — YouTube is API-key auth. Video exists
        // with 4,000 live views against 5,000 counted: flag.
        Http::fake(['https://www.googleapis.com/*' => Http::response(['items' => [['statistics' => ['viewCount' => '4000']]]], 200)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['youtube' => new YoutubeApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 0, 'flagged' => 1, 'skipped' => 0], $result);
        $this->assertTrue($deal->clippingDeal->fresh()->fake_view_flagged);
    }

    public function test_hold_check_marks_youtube_video_deleted_when_items_are_empty(): void
    {
        config(['services.youtube.api_key' => 'test-key']);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        Http::fake(['https://www.googleapis.com/*' => Http::response(['items' => []], 200)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $result = $this->holdCheckService(new SocialApiClientResolver(['youtube' => new YoutubeApiClient]))->checkDue();

        $this->assertSame(['checked' => 1, 'deleted' => 1, 'flagged' => 0, 'skipped' => 0], $result);
        $this->assertNotNull($deal->clippingDeal->fresh()->video_deleted_at);
        $this->assertTrue(PayoutRelease::isBlocked($deal->fresh()));
    }

    public function test_release_stays_blocked_after_the_hold_check_flags_a_deal(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->finalizedDeal('https://www.facebook.com/reel/123456789012345/');
        $this->connectAccount($creator, SocialPlatform::Facebook);

        Http::fake(['https://graph.facebook.com/*' => Http::response(['views' => 3000], 200)]);

        $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
        $this->holdCheckService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]))->checkDue();
        $this->assertTrue($deal->clippingDeal->fresh()->fake_view_flagged);

        // Past the 7-day hold (release due 2027-01-13): still in_hold.
        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);

        $this->assertSame('in_hold', $deal->fresh()->status);
    }

    public function test_hold_check_command_runs_and_reports_counts(): void
    {
        $this->artisan('trendstar:clipping-hold-check')->assertOk()
            ->expectsOutputToContain('Clipping hold check: 0 checked, 0 video(s) deleted, 0 flagged, 0 skipped.');
    }

    // -- helpers -----------------------------------------------------------

    private function holdCheckService(SocialApiClientResolver $resolver): ClippingHoldCheckService
    {
        return new ClippingHoldCheckService($resolver);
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

    /**
     * A finalized deal: 5,000 views counted, BDT 60 earned, in_hold from
     * 2027-01-06, release due 2027-01-13.
     */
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
