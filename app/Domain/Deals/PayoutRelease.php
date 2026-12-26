<?php

namespace App\Domain\Deals;

use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Verification\PayoutMethodGate;
use App\Models\Deal;
use App\Models\User;
use App\Support\DeadlockRetry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Releases payouts whose 7-day hold has ended. No real money moves here —
 * the payout lane sends the bKash/Nagad transfer at release; this only
 * moves the deal to paid_out. Blocked deals stay in_hold:
 *  - clipping deal flagged for fake views (admin only clears it);
 *  - clipping video deleted during the hold;
 *  - #39: creator's destination payout method is unverified.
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
            if (($reason = PayoutMethodGate::reasonForDeal($deal)) !== null) {
                PayoutMethodGate::logBlocked('deal.payout_release_due', $reason, ['deal_id' => $deal->id, 'user_id' => $deal->creator_user_id]);
            }
            // Lock + re-read per deal so a concurrent release run or
            // payout confirm cannot transition/record the deal twice.
            $didRelease = DeadlockRetry::transaction(function () use ($deal, $heldIds, $now) {
                Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
                $deal->refresh();
                $deal->loadMissing('clippingDeal');

                if ($deal->status !== 'in_hold'
                    || $deal->payout_release_at === null
                    || $deal->payout_release_at->greaterThan($now)
                    || in_array((int) $deal->creator_user_id, $heldIds, true)
                    || self::isBlocked($deal)) {
                    return false;
                }

                $deal->forceFill([
                    'status' => 'paid_out',
                    'paid_out_at' => $now,
                ])->save();

                // MERGE (Lane G INTEGRATION §7): terminal state — record the
                // completed deal on the referral ledger (idempotent).
                app(ReferralLedgerService::class)->recordCompletedDeal($deal);

                return true;
            });

            if ($didRelease) {
                $released->push($deal);
            }
        }

        return $released;
    }

    /** Admin-visible reason this deal's payout cannot release, if any. */
    public static function blockReason(Deal $deal): ?string
    {
        if (in_array((int) $deal->creator_user_id, User::heldIds(), true)) {
            return 'Payout blocked: the creator account is on hold.';
        }

        $reason = PayoutMethodGate::reasonForDeal($deal);
        if ($reason !== null) {
            return $reason;
        }

        $clipping = $deal->clippingDeal;
        if ($clipping !== null && $clipping->fake_view_flagged) {
            return 'Payout blocked: clipping deal flagged for fake views.';
        }
        if ($clipping !== null && $clipping->isDeletedDuringHold()) {
            return 'Payout blocked: clipping video deleted during the hold.';
        }

        return null;
    }

    public static function isBlocked(Deal $deal): bool
    {
        if (in_array((int) $deal->creator_user_id, User::heldIds(), true)) {
            return true;
        }

        if (PayoutMethodGate::reasonForDeal($deal) !== null) {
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
