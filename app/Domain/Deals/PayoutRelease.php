<?php

namespace App\Domain\Deals;

use App\Domain\Referral\ReferralLedgerService;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Releases payouts whose 7-day hold has ended. No real money moves here —
 * the payout lane sends the bKash/Nagad transfer at release; this only
 * moves the deal to paid_out. Blocked deals stay in_hold:
 *  - clipping deal flagged for fake views (admin only clears it);
 *  - clipping video deleted during the hold.
 */
final class PayoutRelease
{
    /** @return Collection<int, Deal> the deals that were released */
    public static function releaseDue(?CarbonInterface $now = null): Collection
    {
        $now = $now ?? now();

        $due = Deal::query()
            ->where('status', 'in_hold')
            ->whereNotNull('payout_release_at')
            ->where('payout_release_at', '<=', $now)
            ->with('clippingDeal')
            ->get();

        $released = collect();
        // Brief 8a: a creator on hold gets no payout release.
        $heldIds = User::heldIds();

        foreach ($due as $deal) {
            if (in_array((int) $deal->creator_user_id, $heldIds, true) || self::isBlocked($deal)) {
                continue;
            }

            $deal->forceFill([
                'status' => 'paid_out',
                'paid_out_at' => $now,
            ])->save();

            // MERGE (Lane G INTEGRATION §7): terminal state — record the
            // completed deal on the referral ledger (idempotent).
            app(ReferralLedgerService::class)->recordCompletedDeal($deal);

            $released->push($deal);
        }

        return $released;
    }

    public static function isBlocked(Deal $deal): bool
    {
        if (in_array((int) $deal->creator_user_id, User::heldIds(), true)) {
            return true;
        }

        $clipping = $deal->clippingDeal;

        if ($clipping === null) {
            return false;
        }

        if ($clipping->fake_view_flagged) {
            return true;
        }

        return $clipping->isDeletedDuringHold();
    }
}
