<?php

namespace Tests\Unit;

use App\Domain\Money\ReferralSplit;
use PHPUnit\Framework\TestCase;

class ReferralSplitTest extends TestCase
{
    public function test_first_deal_splits_10_percent_evenly(): void
    {
        $split = ReferralSplit::split(1_000_000, 1, true, true);

        $this->assertSame(1000, $split->decayingRateBps);
        $this->assertSame(500, $split->firstReferrerRateBps);
        $this->assertSame(500, $split->positionHolderRateBps);
        $this->assertSame(50_000, $split->firstReferrerShareMinor);
        $this->assertSame(50_000, $split->positionHolderShareMinor);
        $this->assertSame(100_000, $split->totalMinor);
    }

    public function test_decay_falls_to_1_percent_floor_from_the_10th_deal(): void
    {
        $this->assertSame(600, ReferralSplit::decayingRateBps(5));
        $this->assertSame(100, ReferralSplit::decayingRateBps(10));
        $this->assertSame(100, ReferralSplit::decayingRateBps(15));
        $this->assertSame(100, ReferralSplit::decayingRateBps(100));
    }

    public function test_total_never_exceeds_the_10_percent_cap(): void
    {
        foreach (range(1, 15) as $dealNo) {
            $split = ReferralSplit::split(1_000_000, $dealNo, true, true);
            $this->assertLessThanOrEqual(100_000, $split->totalMinor, "Deal {$dealNo} exceeds the cap.");
        }
    }

    public function test_absent_first_referrer_is_not_reallocated(): void
    {
        $split = ReferralSplit::split(1_000_000, 1, false, true);

        $this->assertSame(0, $split->firstReferrerShareMinor);
        $this->assertSame(50_000, $split->positionHolderShareMinor);
        $this->assertSame(50_000, $split->totalMinor);
    }

    public function test_absent_position_holder_is_not_reallocated(): void
    {
        $split = ReferralSplit::split(1_000_000, 1, true, false);

        $this->assertSame(50_000, $split->firstReferrerShareMinor);
        $this->assertSame(0, $split->positionHolderShareMinor);
        $this->assertSame(50_000, $split->totalMinor);
    }
}
