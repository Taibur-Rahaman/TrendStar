<?php

namespace App\Domain\Referral;

use InvalidArgumentException;

/**
 * Pure referral money math. No database, no HTTP.
 *
 * Locked rules (Profitability §2, 2026-12-06 — newest lock wins):
 *  - Total referral per deal is CAPPED at 10% of the full deal amount.
 *  - The first referrer's rate DECAYS per completed deal of the brand:
 *    10%, 9%, ..., 2%, then 1% for life from deal 10.
 *  - Split: the first referrer gets HALF of the decaying rate, the
 *    position holder gets the REST of the 10% cap.
 *    Deal 1: 5% + 5%. Deal 2: 4.5% + 5.5%. Deal 10+: 0.5% + 9.5%.
 *  - An absent tier's share stays platform profit.
 */
final class ReferralService
{
    public function __construct(
        private readonly int $capBps = 1000,
        private readonly int $decayStartBps = 1000,
        private readonly int $decayStepBps = 100,
        private readonly int $decayFloorBps = 100,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('referral.cap_bps', 1000),
            (int) config('referral.decay_start_bps', 1000),
            (int) config('referral.decay_step_bps', 100),
            (int) config('referral.decay_floor_bps', 100),
        );
    }

    /**
     * Decaying first-referrer rate, in basis points, for the brand's
     * Nth completed deal (1-based). Deal 10 and beyond stay at the floor.
     */
    public function decayRateBps(int $dealNumber): int
    {
        if ($dealNumber < 1) {
            throw new InvalidArgumentException('Deal number starts at 1.');
        }

        return max(
            $this->decayFloorBps,
            $this->decayStartBps - $this->decayStepBps * ($dealNumber - 1)
        );
    }

    public function split(int $amountMinor, int $dealNumber, bool $hasFirst, bool $hasPosition): ReferralSplit
    {
        if ($amountMinor < 0) {
            throw new InvalidArgumentException('Deal amount cannot be negative.');
        }

        $decayBps = $this->decayRateBps($dealNumber);
        $firstBps = intdiv($decayBps, 2);
        $positionBps = $this->capBps - $firstBps;

        return new ReferralSplit(
            amountMinor: $amountMinor,
            dealNumber: $dealNumber,
            decayBps: $decayBps,
            firstBps: $firstBps,
            positionBps: $positionBps,
            capMinor: $this->bpsOf($amountMinor, $this->capBps),
            firstMinor: $hasFirst ? $this->bpsOf($amountMinor, $firstBps) : 0,
            positionMinor: $hasPosition ? $this->bpsOf($amountMinor, $positionBps) : 0,
            hasFirst: $hasFirst,
            hasPosition: $hasPosition,
        );
    }

    /** Integer basis points with half-up rounding to the nearest minor unit. */
    public function bpsOf(int $amountMinor, int $bps): int
    {
        return intdiv($amountMinor * $bps + 5000, 10000);
    }

    /**
     * One person, one code per brand. The identity hash binds a profile
     * ID, an E.164 phone and a normalised full name so the same person
     * cannot hold two places for the same brand under different spellings.
     */
    public static function identityHash(int $profileId, ?string $phoneE164, string $fullName): string
    {
        return hash('sha256', $profileId.'|'.($phoneE164 ?? '').'|'.NameMatcher::normalize($fullName));
    }

    /** Invite code: TS-NAME-4821 — first name word, upper-cased, 4 digits. */
    public function generateCode(string $displayName): string
    {
        $words = preg_split('/\s+/', trim($displayName)) ?: [];
        $letters = preg_replace('/[^A-Z]/', '', mb_strtoupper($words[0] ?? '')) ?? '';
        $letters = mb_substr($letters, 0, 12);

        if ($letters === '') {
            $letters = 'STAR';
        }

        return config('referral.code_prefix', 'TS').'-'.$letters.'-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    public function shareLink(string $code): string
    {
        // Brief 8c: a neutral root path (APP_URL/{CODE}). /r/{code} still works.
        return rtrim((string) config('app.url'), '/').'/'.$code;
    }
}
