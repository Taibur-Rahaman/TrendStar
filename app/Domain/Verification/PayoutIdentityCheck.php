<?php

namespace App\Domain\Verification;

use App\Support\Phone;

/**
 * Self-deal block (Brief 4 / Lane D): the same phone number or the same
 * payout account (bKash/Nagad/bank) must never appear on both sides of a
 * deal. The check compares normalised phones and SHA-256 payout hashes —
 * never raw account numbers.
 *
 * Wiring point: call ::blocked() from the deal-creation flow once a
 * deal-create controller exists in a later brief (Brief 1 has none).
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
}
