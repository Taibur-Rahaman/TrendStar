<?php

namespace Tests\Unit;

use App\Domain\Money\CommissionCalculator;
use App\Domain\Referral\ReferralService;
use Tests\TestCase;

/**
 * Full-deal economics on a ৳10,000 deal (1,000,000 minor units):
 * 30% gross cut, 10% cashback from the creator's 2nd deal of the month,
 * referral capped at 10% of the full deal amount.
 */
class ReferralMoneyTest extends TestCase
{
    private const AMOUNT = 1_000_000; // ৳10,000

    public function test_deal_1_trendstar_keeps_2000_after_referral(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 1);
        $referral = (new ReferralService)->split(self::AMOUNT, 1, true, true);

        $this->assertSame(300_000, $commission->commissionMinor);
        $this->assertSame(0, $commission->cashbackMinor);
        $this->assertSame(700_000, $commission->creatorNetMinor);
        $this->assertSame(100_000, $referral->totalMinor());
        $this->assertSame(200_000, $commission->platformGrossMinor - $referral->totalMinor());
    }

    public function test_deal_2_trendstar_keeps_1000_after_cashback_and_referral(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 2);
        $referral = (new ReferralService)->split(self::AMOUNT, 2, true, true);

        $this->assertSame(300_000, $commission->commissionMinor);
        $this->assertSame(100_000, $commission->cashbackMinor);
        $this->assertSame(800_000, $commission->creatorNetMinor);
        $this->assertSame(45_000, $referral->firstMinor);
        $this->assertSame(55_000, $referral->positionMinor);
        $this->assertSame(100_000, $commission->platformGrossMinor - $referral->totalMinor());
    }

    public function test_deal_10_and_beyond_referral_is_still_capped_at_1000(): void
    {
        foreach ([10, 11, 25] as $dealNumber) {
            $referral = (new ReferralService)->split(self::AMOUNT, $dealNumber, true, true);

            $this->assertSame(100_000, $referral->totalMinor(), "deal $dealNumber");
            $this->assertSame(5_000, $referral->firstMinor, "deal $dealNumber");
            $this->assertSame(95_000, $referral->positionMinor, "deal $dealNumber");
        }
    }

    public function test_absent_tier_share_stays_platform_profit(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 1);
        $referral = (new ReferralService)->split(self::AMOUNT, 1, true, false);

        $this->assertSame(50_000, $referral->totalMinor());
        $this->assertSame(250_000, $commission->platformGrossMinor - $referral->totalMinor());
    }

    public function test_no_referral_means_the_full_cut_is_kept(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 1);
        $referral = (new ReferralService)->split(self::AMOUNT, 1, false, false);

        $this->assertSame(0, $referral->totalMinor());
        $this->assertSame(300_000, $commission->platformGrossMinor);
    }
}
