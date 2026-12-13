<?php

namespace App\Domain\Referral;

/**
 * The two-tier split of the referral cap for one deal (WS-6).
 * All money is in minor units (poisha / cents). The bps fields are the
 * ALLOCATED rates actually paid to each tier (0 for an absent tier);
 * totalBps is their sum.
 */
final class ReferralSplit
{
    public function __construct(
        public readonly int $amountMinor,
        public readonly int $dealNumber,
        public readonly int $totalBps,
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
     * The unallocated part of the cap nobody earned (absent tier, a
     * lowered cap, or no tiers at all). It stays platform profit — it
     * is never given to the other tier. Never negative: split() clamps
     * the tier amounts to the cap.
     */
    public function platformRetainedMinor(): int
    {
        return $this->capMinor - $this->totalMinor();
    }
}
