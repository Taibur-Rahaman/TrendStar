<?php

namespace App\Domain\Referral;

use InvalidArgumentException;

/**
 * Pure referral money math. No database, no HTTP.
 *
 * Locked rules (WS-6, PLAN.md §5.1):
 *  - Total referral per deal is CAPPED at 20% of the full deal amount.
 *  - The first referrer earns 10% on the brand's FIRST completed deal
 *    (deal_number 1), then 1% flat on every later completed deal for
 *    life. There is no decay, and a late-bound first referrer does not
 *    get the 10% rate after deal 1.
 *  - The position holder earns a flat 10% on every completed deal.
 *  - An absent tier's share stays platform profit — never reallocated.
 *  - The enrolment bonus is folded into the first deal's 10%; there is
 *    no separate bonus amount.
 *
 * If an admin lowers the cap below the nominal rates, the first tier
 * is allocated first and the position tier gets only what cap remains.
 */
final class ReferralService
{
    public function __construct(
        private readonly int $capBps = 2000,
        private readonly int $firstDealBps = 1000,
        private readonly int $laterDealBps = 100,
        private readonly int $positionBps = 1000,
    ) {
        foreach ([
            'capBps' => $capBps,
            'firstDealBps' => $firstDealBps,
            'laterDealBps' => $laterDealBps,
            'positionBps' => $positionBps,
        ] as $name => $bps) {
            if ($bps < 0 || $bps > 10000) {
                throw new InvalidArgumentException("{$name} must be between 0 and 10000 basis points.");
            }
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            (int) config('referral.cap_bps', 2000),
            (int) config('referral.first_deal_bps', 1000),
            (int) config('referral.later_deal_bps', 100),
            (int) config('referral.position_bps', 1000),
        );
    }

    /**
     * First-referrer rate, in basis points, for the brand's Nth completed
     * deal (1-based): the first-deal rate on deal 1, the flat later-deal
     * rate on every deal after that.
     */
    public function firstRateBps(int $dealNumber): int
    {
        if ($dealNumber < 1) {
            throw new InvalidArgumentException('Deal number starts at 1.');
        }

        return $dealNumber === 1 ? $this->firstDealBps : $this->laterDealBps;
    }

    /** Position-holder rate, in basis points: flat on every deal. */
    public function positionRateBps(): int
    {
        return $this->positionBps;
    }

    public function split(int $amountMinor, int $dealNumber, bool $hasFirst, bool $hasPosition): ReferralSplit
    {
        if ($amountMinor < 0) {
            throw new InvalidArgumentException('Deal amount cannot be negative.');
        }

        // Allocated rates: first tier has priority under the cap, the
        // position tier takes only the cap that remains. An absent tier
        // allocates 0 and its share is never given to the other tier.
        $nominalFirstBps = $this->firstRateBps($dealNumber);
        $firstBps = $hasFirst ? min($nominalFirstBps, $this->capBps) : 0;
        $positionBps = $hasPosition
            ? min($this->positionBps, max(0, $this->capBps - $firstBps))
            : 0;

        // Amounts are half-up, then clamped to the cap in minor units
        // (first tier first) so rounding on tiny/odd amounts can never
        // push the total over the cap or make the retained share negative.
        $capMinor = $this->bpsOf($amountMinor, $this->capBps);
        $firstMinor = min($this->bpsOf($amountMinor, $firstBps), $capMinor);
        $positionMinor = min($this->bpsOf($amountMinor, $positionBps), $capMinor - $firstMinor);

        return new ReferralSplit(
            amountMinor: $amountMinor,
            dealNumber: $dealNumber,
            totalBps: $firstBps + $positionBps,
            firstBps: $firstBps,
            positionBps: $positionBps,
            capMinor: $capMinor,
            firstMinor: $firstMinor,
            positionMinor: $positionMinor,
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
