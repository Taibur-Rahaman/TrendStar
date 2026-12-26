<?php

namespace App\Domain\Payments;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Domain\Money\CommissionCalculator;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Verification\PayoutIdentityCheck;
use App\Domain\Verification\PayoutMethodGate;
use App\Models\Deal;
use App\Models\DealMilestone;
use App\Models\EscrowHold;
use App\Models\Payout;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Support\DeadlockRetry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Group C owns escrow funding, 30%/cashback counting, milestones, disputes, payouts. */
final class EscrowService
{
    public function __construct(private readonly CommissionCalculator $calculator) {}

    /** Brand funds the deal: stub charge, escrow hold(s), ledger entry. */
    public function fund(Deal $deal, string $gateway = 'sslcommerz'): Deal
    {
        // Single-attempt on purpose: the gateway charge runs inside
        // this transaction, so a deadlock retry could charge twice
        // once a live gateway replaces the stub (see DeadlockRetry).
        return DB::transaction(fn () => $this->fundLocked($deal, $gateway));
    }

    private function fundLocked(Deal $deal, string $gateway): Deal
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        if ($deal->status !== 'awaiting_escrow') {
            throw new InvalidArgumentException('Only an unfunded deal can be funded.');
        }

        // Self-deal block (Batch 2, admin QA #48): the same phone or
        // payout account on both sides of a deal cannot fund it.
        if (PayoutIdentityCheck::blockedForDeal($deal)) {
            throw new InvalidArgumentException(
                'This deal cannot be funded: '.(PayoutIdentityCheck::reasonForDeal($deal) ?? 'the brand and the creator share the same identity.')
            );
        }

        $payment = GatewayStub::charge($deal, $gateway);
        $deal->forceFill(['gateway_fee_minor' => $payment->fee_minor, 'status' => 'funded', 'funded_at' => now()])->save();

        if ($deal->milestone_mode === 'split_50_50' && $deal->milestones()->exists()) {
            foreach ($deal->milestones as $milestone) {
                EscrowHold::create(['deal_id' => $deal->id, 'deal_milestone_id' => $milestone->id, 'amount_minor' => $milestone->amount_minor, 'status' => 'held']);
                $milestone->forceFill(['status' => 'funded'])->save();
            }
        } else {
            EscrowHold::create(['deal_id' => $deal->id, 'amount_minor' => (int) $deal->amount_minor, 'status' => 'held']);
        }

        WalletLedgerEntry::record($deal->brand, 'escrow_funded', -((int) $deal->amount_minor + $payment->fee_minor), $deal, $payment->reference);

        return $deal->fresh();
    }

    /**
     * Finalise the money split at approval time: the deal number in the
     * Dhaka calendar month is only known once the deal is approved, so the
     * 30% cut and the 10% cashback (from deal #2) are finalised here, not at hire.
     */
    public function finaliseApproval(Deal $deal): Deal
    {
        return DeadlockRetry::transaction(fn () => $this->finaliseApprovalLocked($deal));
    }

    private function finaliseApprovalLocked(Deal $deal): Deal
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        if ($deal->status !== 'draft_submitted') {
            throw new InvalidArgumentException('No draft is awaiting review on this deal.');
        }

        // Serialise the monthly deal-number count per creator, so two
        // concurrent approvals cannot both take the same deal number.
        User::query()->whereKey($deal->creator_user_id)->lockForUpdate()->firstOrFail();

        $now = now();
        $number = MonthlyDealCounter::nextNumberFor((int) $deal->creator_user_id, $now);
        $split = $this->calculator->split((int) $deal->amount_minor, $number);

        $deal->forceFill([
            'status' => 'in_hold',
            'approved_at' => $now,
            'payout_release_at' => DealTimeline::payoutReleaseAt($now),
            'commission_minor' => $split->commissionMinor,
            'platform_cut_minor' => $split->commissionMinor, // standard name; commission_minor kept alongside
            'cashback_minor' => $split->cashbackMinor,
            'creator_net_minor' => $split->creatorNetMinor,
        ])->save();

        $releaseAt = $deal->payout_release_at;
        foreach ($deal->escrowHolds as $hold) {
            $hold->forceFill(['release_at' => $releaseAt])->save();
        }
        foreach ($deal->milestones as $milestone) {
            $milestone->forceFill(['hold_release_at' => $releaseAt])->save();
        }

        $this->createPayouts($deal, $split->creatorNetMinor, $releaseAt);

        return $deal->fresh();
    }

    private function createPayouts(Deal $deal, int $creatorNetMinor, mixed $releaseAt): void
    {
        if ($deal->milestone_mode === 'split_50_50' && $deal->milestones()->count() > 0) {
            $milestones = $deal->milestones()->orderBy('sort_order')->get();
            $remaining = $creatorNetMinor;
            foreach ($milestones as $i => $milestone) {
                $amount = $i === $milestones->count() - 1
                    ? $remaining
                    : (int) round($creatorNetMinor * $milestone->amount_minor / max(1, (int) $deal->amount_minor));
                $remaining -= $amount;
                Payout::create([
                    'deal_id' => $deal->id, 'deal_milestone_id' => $milestone->id,
                    'user_id' => $deal->creator_user_id, 'amount_minor' => $amount,
                    'status' => 'queued', 'hold_release_at' => $releaseAt,
                ]);
            }

            return;
        }

        Payout::create([
            'deal_id' => $deal->id, 'user_id' => $deal->creator_user_id,
            'amount_minor' => $creatorNetMinor, 'status' => 'queued', 'hold_release_at' => $releaseAt,
        ]);
    }

    /**
     * Release ONE deal's escrow immediately (admin dispute resolve,
     * outcome resolved_release). Same row transitions as releaseDue(),
     * but per-deal and immediate: the 7-day hold is NOT waited out.
     * Holds held -> released, queued payouts -> ready (the payout
     * queue — the creator still confirms receipt via confirmReceipt(),
     * which is where the wallet credit and paid_out happen).
     * Returns [holds, payouts] counts. No gateway call is made here.
     */
    public function releaseDeal(Deal $deal): array
    {
        return DeadlockRetry::transaction(fn () => $this->releaseDealLocked($deal));
    }

    private function releaseDealLocked(Deal $deal): array
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        $now = now();
        // Brief 8a: a creator on hold gets no payout release. Their
        // payouts stay queued and go out once the hold is lifted.
        $heldIds = User::heldIds();
        $holds = 0;
        foreach ($deal->escrowHolds()->where('status', 'held')->get() as $hold) {
            $hold->forceFill(['status' => 'released', 'released_at' => $now])->save();
            $holds++;
        }
        $payouts = 0;
        foreach ($deal->payouts()->where('status', 'queued')->whereNotIn('user_id', $heldIds)->get() as $payout) {
            // #39: never release to an unverified payout method.
            if (($reason = PayoutMethodGate::reasonForPayout($payout)) !== null) {
                PayoutMethodGate::logBlocked('escrow.release_deal', $reason, ['deal_id' => $deal->id, 'payout_id' => $payout->id, 'user_id' => $payout->user_id]);
                continue;
            }
            $payout->forceFill(['status' => 'ready', 'released_at' => $now])->save();
            if ($payout->deal_milestone_id) {
                DealMilestone::query()->whereKey($payout->deal_milestone_id)->update(['status' => 'released', 'released_at' => $now]);
            }
            $payouts++;
        }

        return [$holds, $payouts];
    }

    /**
     * Refund ONE deal's escrow to the brand (admin dispute resolve,
     * outcome resolved_refund). Full-escrow only — the caller must have
     * validated $amountMinor (DisputeService does: it must equal the
     * held escrow total, or the deal amount when no hold rows exist).
     * Held holds -> 'refunded', queued payouts -> 'cancelled', their
     * milestones -> 'refunded', and the brand's wallet ledger is
     * credited with kind 'refund' (the kind the wallet_ledger schema
     * anticipates). No gateway call is made here: the ledger credit is
     * the book-of-record refund; any gateway/bank reversal is an ops
     * follow-up outside code. The gateway fee charged at funding is
     * NOT refunded. Returns [holds, payouts] counts.
     */
    public function refundDeal(Deal $deal, int $amountMinor, string $reference): array
    {
        return DeadlockRetry::transaction(fn () => $this->refundDealLocked($deal, $amountMinor, $reference));
    }

    private function refundDealLocked(Deal $deal, int $amountMinor, string $reference): array
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        // Holds that exist but are no longer held were already refunded
        // or released: crediting again would pay the brand twice. (The
        // no-hold-rows case keeps the dispute fallback credit.)
        if ($amountMinor > 0
            && ! $deal->escrowHolds()->where('status', 'held')->exists()
            && $deal->escrowHolds()->exists()) {
            throw new InvalidArgumentException('The escrow for this deal is no longer held; it cannot be refunded again.');
        }

        $now = now();
        $holds = 0;
        $milestoneIds = [];
        foreach ($deal->escrowHolds()->where('status', 'held')->get() as $hold) {
            $hold->forceFill(['status' => 'refunded', 'released_at' => $now])->save();
            $holds++;
            if ($hold->deal_milestone_id) {
                $milestoneIds[] = $hold->deal_milestone_id;
            }
        }
        $payouts = 0;
        foreach ($deal->payouts()->where('status', 'queued')->get() as $payout) {
            $payout->forceFill(['status' => 'cancelled'])->save();
            $payouts++;
            if ($payout->deal_milestone_id) {
                $milestoneIds[] = $payout->deal_milestone_id;
            }
        }
        foreach (array_unique($milestoneIds) as $milestoneId) {
            DealMilestone::query()->whereKey($milestoneId)->update(['status' => 'refunded']);
        }

        WalletLedgerEntry::record($deal->brand, 'refund', $amountMinor, $deal, $reference);

        return [$holds, $payouts];
    }

    /** Release every expired hold/payout. Returns [holds, payouts] counts. */
    public function releaseDue(): array
    {
        $now = now();
        // Brief 8a: nothing is released for a creator on hold.
        $heldIds = User::heldIds();
        $holds = 0;
        foreach (EscrowHold::query()->where('status', 'held')->whereNotNull('release_at')->where('release_at', '<=', $now)
            ->whereDoesntHave('deal', fn ($q) => $q->whereIn('creator_user_id', $heldIds))->get() as $hold) {
            // #39: hold stays held while the creator's destination
            // payout method is unverified (mirrors the held-user rule).
            $hold->loadMissing('deal');
            if (($reason = PayoutMethodGate::reasonForUser((int) $hold->deal->creator_user_id)) !== null) {
                PayoutMethodGate::logBlocked('escrow.release_due.hold', $reason, ['deal_id' => $hold->deal_id, 'escrow_hold_id' => $hold->id]);
                continue;
            }
            // Lock + re-read each row so a concurrent release run
            // (scheduler vs admin button) cannot double-count it.
            $released = DeadlockRetry::transaction(function () use ($hold, $now) {
                EscrowHold::query()->whereKey($hold->id)->lockForUpdate()->firstOrFail();
                $hold->refresh();
                if ($hold->status !== 'held' || $hold->release_at === null || $hold->release_at->greaterThan($now)) {
                    return false;
                }
                $hold->forceFill(['status' => 'released', 'released_at' => $now])->save();

                return true;
            });
            $holds += $released ? 1 : 0;
        }
        $payouts = 0;
        foreach (Payout::query()->where('status', 'queued')->whereNotNull('hold_release_at')->where('hold_release_at', '<=', $now)->whereNotIn('user_id', $heldIds)->get() as $payout) {
            // #39: never release to an unverified payout method.
            if (($reason = PayoutMethodGate::reasonForPayout($payout)) !== null) {
                PayoutMethodGate::logBlocked('escrow.release_due.payout', $reason, ['deal_id' => $payout->deal_id, 'payout_id' => $payout->id, 'user_id' => $payout->user_id]);
                continue;
            }
            $released = DeadlockRetry::transaction(function () use ($payout, $now) {
                Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
                $payout->refresh();
                if ($payout->status !== 'queued' || $payout->hold_release_at === null || $payout->hold_release_at->greaterThan($now)) {
                    return false;
                }
                $payout->forceFill(['status' => 'ready', 'released_at' => $now])->save();
                if ($payout->deal_milestone_id) {
                    DealMilestone::query()->whereKey($payout->deal_milestone_id)->update(['status' => 'released', 'released_at' => $now]);
                }

                return true;
            });
            $payouts += $released ? 1 : 0;
        }

        return [$holds, $payouts];
    }

    /** Creator confirms receipt: payout paid out, deal paid_out when all payouts are done, ledger credited. */
    public function confirmReceipt(Payout $payout): Payout
    {
        return DeadlockRetry::transaction(fn () => $this->confirmReceiptLocked($payout));
    }

    private function confirmReceiptLocked(Payout $payout): Payout
    {
        // Lock deal -> payout (the order refund/release use) and re-read
        // both, so concurrent confirms cannot credit the wallet twice.
        $deal = Deal::query()->whereKey($payout->deal_id)->lockForUpdate()->firstOrFail();
        Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
        $payout->refresh();
        $payout->setRelation('deal', $deal);

        if (! $payout->isReleasable()) {
            throw new InvalidArgumentException('This payout is still on hold.');
        }
        if (in_array((int) $payout->user_id, User::heldIds(), true)) {
            throw new InvalidArgumentException('This account is on hold, so payouts are paused.');
        }
        // #39: final release (wallet credit + paid_out) also gated, in
        // case the method was attached/unverified after release to ready.
        if (($reason = PayoutMethodGate::reasonForPayout($payout)) !== null) {
            PayoutMethodGate::logBlocked('escrow.confirm_receipt', $reason, ['deal_id' => $payout->deal_id, 'payout_id' => $payout->id, 'user_id' => $payout->user_id]);
            throw new InvalidArgumentException($reason);
        }
        $payout->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();
        if ($payout->deal_milestone_id) {
            DealMilestone::query()->whereKey($payout->deal_milestone_id)->update(['status' => 'paid_out']);
        }

        $payout->loadMissing('user');
        WalletLedgerEntry::record($payout->user, 'payout_received', (int) $payout->amount_minor, $payout->deal);

        if ($deal->payouts()->where('status', '!=', 'paid_out')->doesntExist()) {
            $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();

            // MERGE (Lane G INTEGRATION §7): terminal state — record the
            // completed deal on the referral ledger (idempotent).
            app(ReferralLedgerService::class)->recordCompletedDeal($deal);
        }

        return $payout->fresh();
    }
}
