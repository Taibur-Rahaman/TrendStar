<?php

namespace App\Domain\Referral;

/**
 * The two-tier split of the 10% referral cap for one deal.
 * All money is in minor units (poisha / cents).
 */
final class ReferralSplit
{
    public function __construct(
        public readonly int $amountMinor,
        public readonly int $dealNumber,
        public readonly int $decayBps,
        public readonly int $firstBps,
        public readonly int $positionBps,
        public readonly int $capMinor,
        public readonly int $firstMinor,
        public readonly int $positionMinor,
        public readonly bool $hasFirst,
        public readonly bool $hasPosition,
    ) {}

    public function totalMinor(): int
    {
        return $this->firstMinor + $this->positionMinor;
    }

    /**
     * The part of the 10% cap nobody earned (absent tier, or no tiers
     * at all). It stays platform profit — it is never given to the
     * other tier.
     */
    public function platformRetainedMinor(): int
    {
        return $this->capMinor - $this->totalMinor();
    }
}
