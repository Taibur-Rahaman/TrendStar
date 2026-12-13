<?php

namespace Tests\Unit;

use App\Domain\Money\CommissionCalculator;
use App\Domain\Referral\ReferralService;
use Tests\TestCase;

/**
 * WS-6 full-deal economics on a ৳10,000 deal (1,000,000 minor units):
 * creator cut 30%, brand fee 0%, cashback 10% of the FULL deal amount
 * from the creator's 2nd completed deal in a calendar month, referral
 * capped at 20% (first referrer 10% on the brand's first completed
 * deal then 1% flat; position holder flat 10%).
 */
class ReferralMoneyTest extends TestCase
{
    private const AMOUNT = 1_000_000; // ৳10,000

    private function platformKeeps(int $dealNumberInMonth, int $brandDealNumber, bool $hasFirst, bool $hasPosition): int
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, $dealNumberInMonth);
        $referral = (new ReferralService)->split(self::AMOUNT, $brandDealNumber, $hasFirst, $hasPosition);

        return $commission->platformGrossMinor - $referral->totalMinor();
    }

    public function test_deal_1_worked_example(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 1);
        $referral = (new ReferralService)->split(self::AMOUNT, 1, true, true);

        $this->assertSame(0, $commission->brandFeeMinor);
        $this->assertSame(300_000, $commission->commissionMinor);
        $this->assertSame(0, $commission->cashbackMinor);
        $this->assertSame(700_000, $commission->creatorNetMinor);
        $this->assertSame(100_000, $referral->firstMinor);
        $this->assertSame(100_000, $referral->positionMinor);
        $this->assertSame(100_000, $commission->platformGrossMinor - $referral->totalMinor());

        // Every minor unit is accounted for.
        $this->assertSame(self::AMOUNT,
            $commission->creatorNetMinor + $referral->totalMinor()
            + ($commission->platformGrossMinor - $referral->totalMinor()));
    }

    public function test_deal_2_with_cashback_worked_example(): void
    {
        $commission = CommissionCalculator::fromConfig()->split(self::AMOUNT, 2);
        $referral = (new ReferralService)->split(self::AMOUNT, 2, true, true);

        $this->assertSame(0, $commission->brandFeeMinor);
        $this->assertSame(300_000, $commission->commissionMinor);
        // Cashback is 10% of the FULL deal amount.
        $this->assertSame(100_000, $commission->cashbackMinor);
        $this->assertSame(800_000, $commission->creatorNetMinor);
        $this->assertSame(10_000, $referral->firstMinor);
        $this->assertSame(100_000, $referral->positionMinor);
        $this->assertSame(90_000, $commission->platformGrossMinor - $referral->totalMinor());

        $this->assertSame(self::AMOUNT,
            $commission->creatorNetMinor + $referral->totalMinor()
            + ($commission->platformGrossMinor - $referral->totalMinor()));
    }

    public function test_deal_10_and_beyond_first_tier_stays_1_percent(): void
    {
        foreach ([10, 11, 25] as $dealNumber) {
            $referral = (new ReferralService)->split(self::AMOUNT, $dealNumber, true, true);

            $this->assertSame(10_000, $referral->firstMinor, "deal $dealNumber");
            $this->assertSame(100_000, $referral->positionMinor, "deal $dealNumber");
            $this->assertSame(110_000, $referral->totalMinor(), "deal $dealNumber");
        }
    }

    public function test_absent_tiers_on_deal_1_stay_platform_profit(): void
    {
        // Without position: first 100,000, platform keeps 200,000.
        $referral = (new ReferralService)->split(self::AMOUNT, 1, true, false);
        $this->assertSame(100_000, $referral->firstMinor);
        $this->assertSame(200_000, $this->platformKeeps(1, 1, true, false));

        // Without first: position 100,000, platform keeps 200,000.
        $referral = (new ReferralService)->split(self::AMOUNT, 1, false, true);
        $this->assertSame(100_000, $referral->positionMinor);
        $this->assertSame(200_000, $this->platformKeeps(1, 1, false, true));

        // Neither: platform keeps the full 300,000 before cashback.
        $this->assertSame(300_000, $this->platformKeeps(1, 1, false, false));
    }

    public function test_absent_tiers_on_deal_2_after_cashback(): void
    {
        // Without position: platform keeps 190,000 after cashback.
        $this->assertSame(190_000, $this->platformKeeps(2, 2, true, false));

        // Without first: platform keeps 100,000 after cashback.
        $this->assertSame(100_000, $this->platformKeeps(2, 2, false, true));

        // Neither, with cashback: 300,000 cut - 100,000 cashback.
        $this->assertSame(200_000, $this->platformKeeps(2, 2, false, false));
    }

    public function test_platform_never_goes_negative_with_cashback_and_referral(): void
    {
        // Worst case is deal 2+ in the month with both tiers present:
        // 300,000 cut - 100,000 cashback - 110,000 referral = 90,000.
        foreach ([2, 3, 10] as $brandDealNumber) {
            $keeps = $this->platformKeeps(2, $brandDealNumber, true, true);
            $this->assertSame(90_000, $keeps, "brand deal $brandDealNumber");
            $this->assertGreaterThanOrEqual(0, $keeps);
        }
    }
}
