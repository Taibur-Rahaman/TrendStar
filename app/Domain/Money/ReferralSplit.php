<?php

namespace App\Domain\Money;

/**
 * Locked split (2026-12-06 00:08): TOTAL per deal is capped at 10% of the
 * deal amount. The decaying rate starts at 10% (1,000 bps) on the brand's
 * first completed deal and falls by 1 point per completed deal to a 1%
 * (100 bps) floor from the 10th deal onward. The first referrer gets half
 * the decaying rate, the position holder gets the rest up to the cap. An
 * absent tier is NOT reallocated to the other tier. A partner change never
 * resets the decay position.
 *
 * This lane computes the split and stores the snapshot only — it moves no money.
 */
final class ReferralSplit
{
    public function __construct(
        public readonly int $decayDealNo,
        public readonly int $decayingRateBps,
        public readonly int $firstReferrerRateBps,
        public readonly int $positionHolderRateBps,
        public readonly int $firstReferrerShareMinor,
        public readonly int $positionHolderShareMinor,
        public readonly int $totalMinor,
    ) {}

    public static function decayingRateBps(int $completedDealNo): int
    {
        // Deal 1 → 1000 bps, deal 2 → 900, … deal 9 → 200, deal 10+ → 100.
        return max(100, 1000 - 100 * (max(1, $completedDealNo) - 1));
    }

    /**
     * @param  int  $amountMinor  Deal amount in minor units.
     * @param  int  $completedDealNo  The brand's Nth completed deal (1-based).
     */
    public static function split(int $amountMinor, int $completedDealNo, bool $hasFirstReferrer, bool $hasPositionHolder): self
    {
        $rate = self::decayingRateBps($completedDealNo);
        $firstBps = $hasFirstReferrer ? intdiv($rate, 2) : 0;
        $positionBps = $hasPositionHolder ? $rate - intdiv($rate, 2) : 0;

        $firstShare = intdiv($amountMinor * $firstBps, 10000);
        $positionShare = intdiv($amountMinor * $positionBps, 10000);

        return new self(
            decayDealNo: max(1, $completedDealNo),
            decayingRateBps: $rate,
            firstReferrerRateBps: $firstBps,
            positionHolderRateBps: $positionBps,
            firstReferrerShareMinor: $firstShare,
            positionHolderShareMinor: $positionShare,
            totalMinor: $firstShare + $positionShare,
        );
    }
}
