<?php

namespace App\Services\Disputes;

use App\Domain\Disputes\DisputeWindow;
use App\Domain\Payments\EscrowService;
use App\Models\Admin;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Notifications\DisputeStatusChanged;
use App\Services\Admin\AdminAudit;
use App\Support\DeadlockRetry;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class DisputeService
{
    /**
     * EscrowService is optional here only so `new DisputeService` keeps
     * working at call sites that only need the guarantee helpers
     * (Admin DisputeController::show); the container injects it when
     * resolve() runs through DI, otherwise it is resolved lazily.
     */
    public function __construct(private readonly ?EscrowService $escrow = null) {}

    private function escrow(): EscrowService
    {
        return $this->escrow ?? app(EscrowService::class);
    }
    public function open(Deal $deal, User $raiser, string $reason, string $description): Dispute
    {
        return DeadlockRetry::transaction(fn () => $this->openLocked($deal, $raiser, $reason, $description));
    }

    private function openLocked(Deal $deal, User $raiser, string $reason, string $description): Dispute
    {
        // Lock the deal so simultaneous opens by the same raiser
        // serialise on the duplicate-open check below.
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        $holdDays = (int) config('trendstar.payout_hold_days', 7);

        if (! DisputeWindow::canOpen($deal->approved_at, null, $holdDays)) {
            throw new InvalidArgumentException(DisputeWindow::reason($deal->approved_at, null, $holdDays));
        }

        if (! in_array($reason, Dispute::REASONS, true)) {
            throw new InvalidArgumentException("Unknown dispute reason: {$reason}");
        }

        // Double-submit guard: the same person cannot stack a second open
        // dispute on the same deal (each open dispute could otherwise be
        // resolved separately against the same escrow).
        if (Dispute::query()->where('deal_id', $deal->id)
            ->where('raised_by_user_id', $raiser->id)
            ->where('status', 'open')->exists()) {
            throw new InvalidArgumentException('You already have an open dispute on this deal.');
        }

        return Dispute::create([
            'deal_id' => $deal->id,
            'raised_by_user_id' => $raiser->id,
            'reason' => $reason,
            'description' => $description,
            'status' => 'open',
            'currency' => $deal->currency ?? 'BDT',
        ]);
    }

    /**
     * Guarantee scope is PAIR (merge-locked): the Guarantee covers the first
     * deal of a brand↔creator pair, not the brand's first deal platform-wide.
     * A replacement is only available on that first pair deal.
     */
    public function isFirstDealForPair(Deal $deal): bool
    {
        return ! Deal::where('brand_user_id', $deal->brand_user_id)
            ->where('creator_user_id', $deal->creator_user_id)
            ->where('id', '!=', $deal->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
    }

    public function isGuaranteeCovered(Deal $deal): bool
    {
        return (bool) config('trendstar.guarantee.enabled', true) && $this->isFirstDealForPair($deal);
    }

    public function addNote(Dispute $dispute, Admin $admin, string $note): Dispute
    {
        $dispute->forceFill(['admin_note' => $note])->save();

        return $dispute->refresh();
    }

    /**
     * @param  string  $outcome  resolved_refund|resolved_release|resolved_replacement|closed
     *
     * Money execution (admin-triggered only — the admin pressing Resolve
     * in the panel; no automation, no scheduled auto-refund, no live
     * gateway call):
     * - resolved_refund: the escrow is refunded to the brand in full via
     *   EscrowService::refundDeal() (held holds -> 'refunded', queued
     *   payouts -> 'cancelled', brand wallet credited kind 'refund') and
     *   the deal moves to 'refunded'. Full-escrow only: there is no
     *   partial-hold primitive and the creator payout must not be
     *   recomputed here (commission math is locked), so a partial amount
     *   is rejected instead of half-moved. The gateway fee is not
     *   refunded. Resolving records the EXECUTED amount on the dispute
     *   when the admin left the amount blank.
     * - resolved_release: the escrow is released to the payout queue
     *   immediately via EscrowService::releaseDeal() (held holds ->
     *   'released', queued payouts -> 'ready', the 7-day hold is not
     *   waited out) and the deal moves to 'released'. The creator still
     *   confirms receipt afterwards (EscrowService::confirmReceipt()),
     *   which is where the wallet credit and paid_out happen.
     * - resolved_replacement / closed: no money moves (replacement stays
     *   Guarantee-gated exactly as before).
     * Every execution writes its own AdminAuditLog row
     * (dispute.refund_executed / dispute.release_executed) in addition
     * to the controller's dispute.resolve row. The dispute update and
     * the money execution run in one transaction, and an already
     * resolved dispute cannot be resolved again (no double refund).
     */
    public function resolve(Dispute $dispute, Admin $admin, string $outcome, ?string $resolution = null, ?int $refundAmountMinor = null): Dispute
    {
        // Lock dispute -> deal and re-read both inside the transaction:
        // every guard and the refund amount are computed from locked
        // state, so two simultaneous resolves (or a resolve racing a
        // payout confirm) cannot both move the escrow.
        [$dispute, $from] = DeadlockRetry::transaction(function () use ($dispute, $admin, $outcome, $resolution, $refundAmountMinor) {
            Dispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            $dispute->refresh();
            $deal = Deal::query()->whereKey($dispute->deal_id)->lockForUpdate()->firstOrFail();
            $dispute->setRelation('deal', $deal);

            $allowed = ['resolved_refund', 'resolved_release', 'resolved_replacement', 'closed'];
            if (! in_array($outcome, $allowed, true)) {
                throw new InvalidArgumentException("Unknown dispute outcome: {$outcome}");
            }

            if ($dispute->status === 'closed') {
                throw new InvalidArgumentException('This dispute is already closed.');
            }

            if ($dispute->isResolved()) {
                throw new InvalidArgumentException('This dispute is already resolved.');
            }

            if ($outcome === 'resolved_replacement') {
                if (! $this->isGuaranteeCovered($deal)) {
                    throw new InvalidArgumentException('A replacement is Guarantee-only: it applies to the first deal of this brand and creator pair.');
                }
            }

            if ($outcome === 'resolved_refund' && $refundAmountMinor !== null && $refundAmountMinor < 0) {
                throw new InvalidArgumentException('A refund amount cannot be negative.');
            }

            // A partial or over-escrow amount fails with no money moved.
            $refundAmount = $outcome === 'resolved_refund'
                ? $this->refundAmountFor($dispute, $refundAmountMinor)
                : null;

            $from = $dispute->status;

            if ($outcome === 'resolved_refund') {
                [$holdsRefunded, $payoutsCancelled] = $this->escrow()->refundDeal($deal, $refundAmount, "dispute-{$dispute->id}");
                $deal->forceFill(['status' => 'refunded'])->save();
                AdminAudit::log($admin, 'dispute.refund_executed', Dispute::class, $dispute->id, [
                    'deal_id' => $deal->id,
                    'refund_amount_minor' => $refundAmount,
                    'holds_refunded' => $holdsRefunded,
                    'payouts_cancelled' => $payoutsCancelled,
                ]);
            }

            if ($outcome === 'resolved_release') {
                [$holdsReleased, $payoutsReadied] = $this->escrow()->releaseDeal($deal);
                if ($deal->status === 'in_hold') {
                    $deal->forceFill(['status' => 'released'])->save();
                }
                AdminAudit::log($admin, 'dispute.release_executed', Dispute::class, $dispute->id, [
                    'deal_id' => $deal->id,
                    'holds_released' => $holdsReleased,
                    'payouts_readied' => $payoutsReadied,
                ]);
            }

            $dispute->forceFill([
                'status' => $outcome,
                'resolution' => $resolution,
                'refund_amount_minor' => $outcome === 'resolved_refund' ? $refundAmount : $dispute->refund_amount_minor,
                'resolved_by_admin_id' => $admin->id,
                'resolved_at' => now(),
            ])->save();

            return [$dispute, $from];
        });

        $dispute = $dispute->refresh();

        $recipients = collect([
            User::find($dispute->deal->brand_user_id),
            User::find($dispute->deal->creator_user_id),
        ])->filter();
        Notification::send($recipients, new DisputeStatusChanged($dispute, $from, $outcome));

        return $dispute;
    }

    /**
     * The amount a refund actually moves. Full-escrow only: the amount
     * must equal the escrow still held (the held holds' total, or the
     * deal amount when the deal has no hold rows). A blank amount means
     * "the full escrow". Anything else is rejected — there is no
     * partial-hold primitive and no payout recompute here.
     */
    private function refundAmountFor(Dispute $dispute, ?int $requestedMinor): int
    {
        $deal = $dispute->deal;

        // Money that already left escrow can never be refunded from it.
        if ($deal->payouts()->whereIn('status', ['ready', 'paid_out'])->exists()) {
            throw new InvalidArgumentException('The escrow for this deal has already been released; it cannot be refunded.');
        }

        $heldTotal = (int) $deal->escrowHolds()->where('status', 'held')->sum('amount_minor');
        // The deal-amount fallback applies only when NO hold rows exist.
        // Holds that exist but are no longer held were already refunded or
        // released — falling back to the full amount here would credit the
        // brand a second time (e.g. a second dispute on the same deal).
        if ($heldTotal === 0 && $deal->escrowHolds()->exists()) {
            throw new InvalidArgumentException('The escrow for this deal is no longer held; it cannot be refunded again.');
        }
        $fullAmount = $heldTotal > 0 ? $heldTotal : (int) $deal->amount_minor;
        $amount = $requestedMinor ?? $fullAmount;

        if ($amount <= 0) {
            throw new InvalidArgumentException('A refund amount must be greater than zero.');
        }

        if ($amount !== $fullAmount) {
            throw new InvalidArgumentException("Only a full refund of the held escrow ({$fullAmount} minor) is supported; partial refunds cannot be executed safely.");
        }

        return $amount;
    }
}
