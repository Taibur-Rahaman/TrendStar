<?php

namespace Tests\Feature;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealTimelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_auto_approve_and_hold_windows(): void
    {
        $t = CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC');

        $this->assertEquals($t->addHours(72), DealTimeline::draftReviewDueAt($t));
        $this->assertEquals($t->addHours(48), DealTimeline::autoApproveAt($t));
        $this->assertEquals($t->addDays(7), DealTimeline::payoutReleaseAt($t));
    }

    public function test_marking_a_deal_approved_starts_the_seven_day_hold(): void
    {
        [$brand, $creator] = $this->users();
        $deal = Deal::create(['reference' => 'TS-20418', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id, 'title' => 'Reel', 'amount_minor' => 2_500_000]);

        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00'));
        $deal->markApproved();

        $this->assertSame('in_hold', $deal->status);
        $this->assertEquals(CarbonImmutable::parse('2026-12-12 12:00:00'), $deal->payout_release_at);
    }

    public function test_monthly_counter_resets_on_the_dhaka_calendar_month(): void
    {
        [$brand, $creator] = $this->users();

        // 2026-11-30 19:00 UTC is already 1 December in Dhaka (UTC+6).
        Deal::create(['reference' => 'TS-1', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id, 'title' => 'a', 'amount_minor' => 100, 'approved_at' => '2026-11-30 19:00:00']);
        Deal::create(['reference' => 'TS-2', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id, 'title' => 'b', 'amount_minor' => 100, 'approved_at' => '2026-11-20 10:00:00']);

        $this->assertSame(2, MonthlyDealCounter::nextNumberFor($creator->id, CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC')));
        $this->assertSame(2, MonthlyDealCounter::nextNumberFor($creator->id, CarbonImmutable::parse('2026-11-25 10:00:00', 'UTC')));
        $this->assertSame(1, MonthlyDealCounter::nextNumberFor($creator->id, CarbonImmutable::parse('2027-01-02 10:00:00', 'UTC')));
    }

    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }
}
