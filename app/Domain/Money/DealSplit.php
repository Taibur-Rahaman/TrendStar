<?php

namespace App\Domain\Money;

/**
 * The result of splitting one deal amount. All values are in minor units
 * (poisha for BDT, cents for USD) so no float rounding ever touches money.
 */
final class DealSplit
{
    public function __construct(
        public readonly int $amountMinor,          // what the brand pays for the work (brand fee is 0%)
        public readonly int $brandFeeMinor,        // always 0 under the locked plan
        public readonly int $commissionMinor,      // 30% kept by TrendStar
        public readonly int $cashbackMinor,        // 10% back from the 2nd deal of the month, else 0
        public readonly int $creatorNetMinor,      // amount - commission + cashback
        public readonly int $platformGrossMinor,   // commission - cashback (before any internal costs)
        public readonly int $dealNumberInMonth,
    ) {}

    public function brandPaysMinor(): int
    {
        return $this->amountMinor + $this->brandFeeMinor;
    }
}
