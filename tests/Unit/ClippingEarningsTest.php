<?php

namespace Tests\Unit;

use App\Domain\Clipping\ClippingEarnings;
use App\Models\Campaign;
use App\Models\ClippingDeal;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClippingEarningsTest extends TestCase
{
    use RefreshDatabase;

    public function test_window_is_thirty_days_from_the_post(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');

        $this->assertEquals(
            CarbonImmutable::parse('2027-01-05 10:00:00'),
            ClippingEarnings::windowEndsAt($clipping)
        );
    }

    public function test_latest_in_window_snapshot_is_counted(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');
        $clipping->snapshots()->create(['views_total' => 1000, 'read_at' => '2026-12-10 10:00:00', 'source' => 'api']);
        $clipping->snapshots()->create(['views_total' => 4500, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);

        $this->assertSame(4500, ClippingEarnings::countedViews($clipping));
    }

    public function test_post_window_snapshot_is_ignored(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');
        $clipping->snapshots()->create(['views_total' => 3000, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);
        // Read after the window ends (2027-01-05): recorded, never counted.
        $clipping->snapshots()->create(['views_total' => 99999, 'read_at' => '2027-01-10 10:00:00', 'source' => 'api']);

        $this->assertSame(3000, ClippingEarnings::countedViews($clipping));
    }

    public function test_pre_post_snapshot_is_ignored(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');
        // Read before the post went live.
        $clipping->snapshots()->create(['views_total' => 777, 'read_at' => '2026-12-05 10:00:00', 'source' => 'api']);

        $this->assertSame(0, ClippingEarnings::countedViews($clipping));
    }

    public function test_deletion_cutoff_stops_counting_at_deletion(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00', deletedAt: '2026-12-16 10:00:00');
        $clipping->snapshots()->create(['views_total' => 2000, 'read_at' => '2026-12-10 10:00:00', 'source' => 'api']);
        // Read after the video was deleted: never counted.
        $clipping->snapshots()->create(['views_total' => 8000, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);

        $this->assertSame(2000, ClippingEarnings::countedViews($clipping));
    }

    public function test_earnings_are_pro_rata_per_thousand_views(): void
    {
        // 2,500 views at BDT 12 per 1,000 = BDT 30 = 3,000 minor.
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00', rateMinor: 1200, budgetMinor: 1_000_000);
        $clipping->snapshots()->create(['views_total' => 2500, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);

        $this->assertSame(3000, ClippingEarnings::earningsMinor($clipping));
    }

    public function test_earnings_are_capped_at_the_budget(): void
    {
        // 1,000,000 views at BDT 12 per 1,000 would earn BDT 12,000 — capped at the BDT 5,000 budget.
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00', rateMinor: 1200, budgetMinor: 500_000);
        $clipping->snapshots()->create(['views_total' => 1_000_000, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);

        $this->assertSame(500_000, ClippingEarnings::earningsMinor($clipping));
    }

    public function test_zero_views_earn_nothing(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');

        $this->assertSame(0, ClippingEarnings::countedViews($clipping));
        $this->assertSame(0, ClippingEarnings::earningsMinor($clipping));
    }

    // -- WS-5A (A2): API snapshots are preferred over manual ones --------

    public function test_latest_api_snapshot_wins_over_a_newer_manual_snapshot(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');
        // Older API count, newer manual count: the platform's own figure wins.
        $clipping->snapshots()->create(['views_total' => 4500, 'read_at' => '2026-12-10 10:00:00', 'source' => 'api']);
        $clipping->snapshots()->create(['views_total' => 9000, 'read_at' => '2026-12-20 10:00:00', 'source' => 'manual']);

        $this->assertSame(4500, ClippingEarnings::countedViews($clipping));
    }

    public function test_latest_manual_snapshot_wins_when_no_api_snapshot_exists(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00');
        $clipping->snapshots()->create(['views_total' => 1000, 'read_at' => '2026-12-10 10:00:00', 'source' => 'manual']);
        $clipping->snapshots()->create(['views_total' => 4500, 'read_at' => '2026-12-20 10:00:00', 'source' => 'manual']);

        $this->assertSame(4500, ClippingEarnings::countedViews($clipping));
    }

    public function test_api_preference_respects_the_deletion_cutoff_for_both_sources(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00', deletedAt: '2026-12-16 10:00:00');
        // API snapshot after deletion: never counted, even though it is API.
        $clipping->snapshots()->create(['views_total' => 8000, 'read_at' => '2026-12-20 10:00:00', 'source' => 'api']);
        // Manual snapshot before deletion: counted (no API snapshot in the cut-off window).
        $clipping->snapshots()->create(['views_total' => 2000, 'read_at' => '2026-12-10 10:00:00', 'source' => 'manual']);

        $this->assertSame(2000, ClippingEarnings::countedViews($clipping));
    }

    public function test_api_snapshot_before_deletion_still_wins_over_a_newer_manual_one(): void
    {
        $clipping = $this->clippingDeal(postedAt: '2026-12-06 10:00:00', deletedAt: '2026-12-16 10:00:00');
        $clipping->snapshots()->create(['views_total' => 1500, 'read_at' => '2026-12-10 10:00:00', 'source' => 'api']);
        $clipping->snapshots()->create(['views_total' => 8000, 'read_at' => '2026-12-12 10:00:00', 'source' => 'manual']);

        $this->assertSame(1500, ClippingEarnings::countedViews($clipping));
    }

    private function clippingDeal(string $postedAt, ?string $deletedAt = null, int $rateMinor = 1200, int $budgetMinor = 1_000_000): ClippingDeal
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);

        // user_id is guarded on Campaign; create through the relation.
        $campaign = $brand->campaigns()->create([
            'title' => 'Clip this',
            'category' => 'food',
            'budget_min_minor' => $budgetMinor,
            'budget_max_minor' => $budgetMinor,
            'is_clipping' => true,
            'clipping_rate_per_1000_minor' => $rateMinor,
        ]);

        $deal = Deal::create([
            'reference' => 'TS-'.strtoupper(uniqid()),
            'campaign_id' => $campaign->id,
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'title' => 'Clip this',
            'source' => 'clipping',
            'amount_minor' => $budgetMinor,
            'status' => 'posted',
        ]);

        return ClippingDeal::create([
            'deal_id' => $deal->id,
            'campaign_id' => $campaign->id,
            'rate_per_1000_minor' => $rateMinor,
            'category' => 'food',
            'budget_minor' => $budgetMinor,
            'posted_at' => $postedAt,
            'view_window_start' => $postedAt,
            'view_window_end' => CarbonImmutable::parse($postedAt)->addDays(30),
            'video_deleted_at' => $deletedAt,
        ]);
    }
}
