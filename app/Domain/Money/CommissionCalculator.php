<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/**
 * Locked plan rules (trendstar-plan.md):
 *  - Brand pays 0% on top of the creator's rate.
 *  - TrendStar keeps 30% of the full deal amount (base + add-ons).
 *  - The creator gets 10% of the deal amount back, but only from their
 *    2nd completed deal in a calendar month. The 1st deal of the month earns no cashback.
 *
 * Percentages come from config/trendstar.php so the numbers live in one place.
 * Gateway fees are charged to the brand separately at checkout and are not part of this split.
 */
final class CommissionCalculator
{
    public function __construct(
        private readonly int $brandFeePercent,
        private readonly int $commissionPercent,
        private readonly int $cashbackPercent,
        private readonly int $cashbackFromDealNumber,
    ) {
        if ($cashbackPercent > $commissionPercent) {
            throw new InvalidArgumentException('Cashback cannot exceed the commission.');
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            (int) config('trendstar.brand_fee_percent'),
            (int) config('trendstar.creator_commission_percent'),
            (int) config('trendstar.monthly_cashback_percent'),
            (int) config('trendstar.cashback_from_deal_number'),
        );
    }

    /**
     * @param  int  $amountMinor  Deal amount in minor units.
     * @param  int  $dealNumberInMonth  1 for the creator's first completed deal this calendar month, 2 for the second, ...
     */
    public function split(int $amountMinor, int $dealNumberInMonth): DealSplit
    {
        if ($amountMinor < 0) {
            throw new InvalidArgumentException('Deal amount cannot be negative.');
        }
        if ($dealNumberInMonth < 1) {
            throw new InvalidArgumentException('Deal number in month starts at 1.');
        }

        $brandFee = $this->percentOf($amountMinor, $this->brandFeePercent);
        $commission = $this->percentOf($amountMinor, $this->commissionPercent);
        $cashback = $dealNumberInMonth >= $this->cashbackFromDealNumber
            ? $this->percentOf($amountMinor, $this->cashbackPercent)
            : 0;

        return new DealSplit(
            amountMinor: $amountMinor,
            brandFeeMinor: $brandFee,
            commissionMinor: $commission,
            cashbackMinor: $cashback,
            creatorNetMinor: $amountMinor - $commission + $cashback,
            platformGrossMinor: $commission - $cashback,
            dealNumberInMonth: $dealNumberInMonth,
        );
    }

    /** Integer percentage with half-up rounding to the nearest minor unit. */
    private function percentOf(int $amountMinor, int $percent): int
    {
        return intdiv($amountMinor * $percent + 50, 100);
    }
}
