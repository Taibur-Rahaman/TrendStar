<?php

namespace App\Domain\LaneI;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Domain\Money\CommissionCalculator;
use App\Domain\Money\DealSplit;
use Carbon\CarbonInterface;

/**
 * Shared money rules for Lane I payouts (live takeovers, affiliate sales,
 * challenge prizes).
 *
 * Locked plan rules, read from config/trendstar.php with the locked
 * defaults as fallback so a missing key can never silently zero the cut:
 *  - TrendStar keeps 30% of every amount.
 *  - The creator gets 10% back, but only from their 2nd completed deal
 *    in a calendar month (Asia/Dhaka).
 *  - Every payout is held 7 days after approval before release.
 */
final class LaneIPayoutSplit
{
    public static function calculator(): CommissionCalculator
    {
        return new CommissionCalculator(
            (int) config('trendstar.brand_fee_percent', 0),
            (int) config('trendstar.creator_commission_percent', 30),
            (int) config('trendstar.monthly_cashback_percent', 10),
            (int) config('trendstar.cashback_from_deal_number', 2),
        );
    }

    /**
     * Split one payout amount for a creator, counting which deal of the
     * calendar month this is (cashback starts at deal #2).
     */
    public static function split(int $amountMinor, int $creatorUserId, CarbonInterface $approvedAt): DealSplit
    {
        $dealNumber = MonthlyDealCounter::nextNumberFor($creatorUserId, $approvedAt);

        return self::calculator()->split($amountMinor, $dealNumber);
    }

    public static function payoutReleaseAt(CarbonInterface $approvedAt): CarbonInterface
    {
        return DealTimeline::payoutReleaseAt($approvedAt);
    }

    /** 30% of an amount, half-up rounded to the nearest minor unit. */
    public static function platformCutOf(int $amountMinor): int
    {
        return intdiv($amountMinor * (int) config('trendstar.creator_commission_percent', 30) + 50, 100);
    }
}
