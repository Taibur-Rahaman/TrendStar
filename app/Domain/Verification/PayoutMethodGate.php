<?php

namespace App\Domain\Verification;

use App\Models\Deal;
use App\Models\Payout;
use App\Models\PayoutMethod;
use App\Models\ReferralPayout;
use Illuminate\Support\Facades\Log;

/**
 * #39: an unverified payout method must not receive a payout release.
 *
 * Destination resolution: the method attached to the payout row wins;
 * otherwise the payee's default method is the destination. If that
 * method exists and is_verified is false, release is blocked with a
 * reason an admin can see (admin deal page + warning log). A verified
 * method passes — including methods verified before this gate existed
 * (grandfathered by being verified). No method at all keeps the prior
 * behaviour (wallet-ledger bookkeeping only); flagged for Sir in the
 * 2026-12-26 report rather than silently changing that here.
 */
final class PayoutMethodGate
{
    public static function reasonForMethod(?PayoutMethod $method): ?string
    {
        if ($method === null || $method->is_verified) {
            return null;
        }

        return 'Payout blocked: the destination payout method ('
            .$method->maskedAccount().') is not verified yet. '
            .'An admin must verify it in the verification queue before this payout can be released.';
    }

    /** Destination for a user with no row-attached method: their default. */
    public static function reasonForUser(int $userId): ?string
    {
        $default = PayoutMethod::query()
            ->where('user_id', $userId)
            ->where('is_default', true)
            ->first();

        return self::reasonForMethod($default);
    }

    public static function reasonForPayout(Payout $payout): ?string
    {
        $attached = $payout->payout_method_id !== null
            ? PayoutMethod::query()->find($payout->payout_method_id)
            : null;

        return self::reasonForMethod($attached)
            ?? ($attached === null ? self::reasonForUser((int) $payout->user_id) : null);
    }

    public static function reasonForReferralPayout(ReferralPayout $payout): ?string
    {
        $attached = $payout->payout_method_id !== null
            ? PayoutMethod::query()->find($payout->payout_method_id)
            : null;

        return self::reasonForMethod($attached)
            ?? ($attached === null ? self::reasonForUser((int) $payout->user_id) : null);
    }

    /**
     * Deal-level reason (PayoutRelease / admin deal page): any unpaid
     * payout row blocked, else the creator's default method.
     */
    public static function reasonForDeal(Deal $deal): ?string
    {
        foreach ($deal->payouts()->whereIn('status', ['queued', 'ready'])->get() as $payout) {
            $reason = self::reasonForPayout($payout);
            if ($reason !== null) {
                return $reason;
            }
        }

        return self::reasonForUser((int) $deal->creator_user_id);
    }

    /** Admin-visible trail for a blocked scheduled/admin release. */
    public static function logBlocked(string $path, string $reason, array $context = []): void
    {
        Log::warning('payout.release_blocked_unverified_method', array_merge([
            'path' => $path,
            'reason' => $reason,
        ], $context));
    }
}
