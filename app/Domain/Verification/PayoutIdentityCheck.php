<?php

namespace App\Domain\Verification;

use App\Models\Deal;
use App\Models\PayoutMethod;
use App\Models\User;
use App\Support\Phone;

/**
 * Self-deal block (Brief 4 / Lane D): the same phone number or the same
 * payout account (bKash/Nagad/bank) must never appear on both sides of a
 * deal. The check compares normalised phones and SHA-256 payout hashes —
 * never raw account numbers.
 *
 * Enforcement (Batch 2, admin QA #48): ::blockedForDeal() is called by
 * EscrowService::fund() and ClippingDealService::fund() — a deal whose
 * two sides share a phone or a payout account cannot be funded.
 * The monitor page still shows the same flag for display.
 */
final class PayoutIdentityCheck
{
    /**
     * @param  string|null  $brandPhone  Brand-side phone (any format).
     * @param  string|null  $creatorPhone  Creator-side phone (any format).
     * @param  string|null  $brandPayoutHash  SHA-256 of the brand payout ref.
     * @param  string|null  $creatorPayoutHash  SHA-256 of the creator payout ref.
     */
    public static function blocked(?string $brandPhone, ?string $creatorPhone, ?string $brandPayoutHash = null, ?string $creatorPayoutHash = null): bool
    {
        return self::samePhone($brandPhone, $creatorPhone)
            || self::samePayoutAccount($brandPayoutHash, $creatorPayoutHash);
    }

    public static function samePhone(?string $a, ?string $b): bool
    {
        $na = Phone::normalize($a);
        $nb = Phone::normalize($b);

        return $na !== null && $na === $nb;
    }

    public static function samePayoutAccount(?string $hashA, ?string $hashB): bool
    {
        if ($hashA === null || $hashB === null || $hashA === '' || $hashB === '') {
            return false;
        }

        return hash_equals(mb_strtolower($hashA), mb_strtolower($hashB));
    }

    public static function reason(?string $brandPhone, ?string $creatorPhone, ?string $brandPayoutHash = null, ?string $creatorPayoutHash = null): ?string
    {
        if (self::samePhone($brandPhone, $creatorPhone)) {
            return 'The brand and the creator share the same phone number.';
        }

        if (self::samePayoutAccount($brandPayoutHash, $creatorPayoutHash)) {
            return 'The brand and the creator share the same payout account.';
        }

        return null;
    }

    /**
     * Deal-aware form of ::blocked(): loads both sides' phones and
     * latest payout-account hashes from the database. Used by the
     * funding services; the monitor page loads the same values itself.
     */
    public static function blockedForDeal(Deal $deal): bool
    {
        return self::blocked(
            self::phoneFor((int) $deal->brand_user_id),
            self::phoneFor((int) $deal->creator_user_id),
            self::payoutHashFor((int) $deal->brand_user_id),
            self::payoutHashFor((int) $deal->creator_user_id),
        );
    }

    /** Deal-aware form of ::reason(). */
    public static function reasonForDeal(Deal $deal): ?string
    {
        return self::reason(
            self::phoneFor((int) $deal->brand_user_id),
            self::phoneFor((int) $deal->creator_user_id),
            self::payoutHashFor((int) $deal->brand_user_id),
            self::payoutHashFor((int) $deal->creator_user_id),
        );
    }

    private static function phoneFor(int $userId): ?string
    {
        return User::where('id', $userId)->value('phone');
    }

    private static function payoutHashFor(int $userId): ?string
    {
        return PayoutMethod::where('user_id', $userId)->orderByDesc('id')->value('account_ref_hash');
    }
}
