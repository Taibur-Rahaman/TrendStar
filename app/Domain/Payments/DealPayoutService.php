<?php

namespace App\Domain\Payments;

use App\Enums\PayoutMethod;
use App\Models\Deal;
use App\Models\User;
use App\Support\DeadlockRetry;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Record + route only — NO live money moves here. Selects the payout
 * method/channel for a deal and records creator receipt confirmation
 * on non-escrow rails. Commission / referral math is identical on
 * every rail; only the route differs.
 */
final class DealPayoutService
{
    /**
     * Select the payout method for a deal. Crypto requires a wallet
     * address; an invalid channel is rejected; the method cannot change
     * after the payout has happened — and, since H2, not after the deal
     * is funded either (a funded escrow hold must never be stranded by a
     * unilateral rail switch).
     */
    public function selectMethod(Deal $deal, PayoutMethod $method, string $channel, array $details = []): Deal
    {
        return DeadlockRetry::transaction(fn () => $this->selectMethodLocked($deal, $method, $channel, $details));
    }

    private function selectMethodLocked(Deal $deal, PayoutMethod $method, string $channel, array $details): Deal
    {
        // Lock + re-read so a rail switch cannot race funding/payout.
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();
        // Eager-load the campaign up front: strict mode forbids lazy-loading it later.
        $deal->loadMissing('campaign');

        if ($deal->paid_out_at !== null || $deal->payout_confirmed_at !== null || $deal->status === 'paid_out') {
            throw new RuntimeException('The payout method cannot be changed after payout.');
        }

        // H2 (defense in depth behind DealPolicy::selectPayoutRail): the
        // rail is locked once money is in — funded status or any escrow
        // hold on the deal.
        if ($deal->isFunded() || $deal->escrowHolds()->exists()) {
            throw new RuntimeException('The payout method cannot be changed after the deal is funded.');
        }

        if (! in_array($channel, $method->channels(), true)) {
            throw new InvalidArgumentException("Channel '{$channel}' is not valid for {$method->label()}.");
        }

        if ($method->requiresWalletAddress() && empty($details['wallet_address'])) {
            throw new InvalidArgumentException('A wallet address is required for crypto payout.');
        }

        $deal->forceFill([
            'payout_method' => $method->value,
            'payout_channel' => $channel,
            'payout_details' => $details === [] ? null : $details,
            'guarantee_applies' => $method->guaranteeApplies(),
        ])->save();

        return $deal->refresh();
    }

    /**
     * Creator confirms receipt on a non-escrow rail, closing the deal
     * as paid_out. Escrow cannot close this way — it follows the
     * 7-day hold flow instead. Only the deal's creator can confirm.
     *
     * H2: a fresh deal cannot be closed — the work must have reached a
     * closable state (funded, draft submitted, approved/in hold, or
     * posted), and the deal must have no open escrow hold and no unpaid
     * escrow payouts. Otherwise a creator could close a deal as paid
     * with no work done and no payment, stranding the brand's funded
     * escrow hold. Deals that went through escrow close through the
     * escrow payout flow (Lane C), never here.
     */
    public function confirmReceipt(Deal $deal, User $creator): Deal
    {
        $deal = DeadlockRetry::transaction(fn () => $this->confirmReceiptLocked($deal, $creator));

        // Logged after commit, once: inside the transaction a
        // deadlock retry would write the log line twice.
        Log::info('deal.receipt_confirmed', [
            'deal_id' => $deal->id,
            'creator_user_id' => $creator->id,
            'method' => $deal->payout_method,
        ]);

        return $deal;
    }

    private function confirmReceiptLocked(Deal $deal, User $creator): Deal
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();
        $deal->loadMissing('campaign');

        if ((int) $deal->creator_user_id !== (int) $creator->id) {
            throw new InvalidArgumentException('Only the deal creator can confirm receipt.');
        }

        if ($deal->payoutMethod() === PayoutMethod::Escrow) {
            throw new RuntimeException('Escrow deals cannot close by receipt confirmation; the 7-day hold flow applies instead.');
        }

        if ($deal->paid_out_at !== null || $deal->status === 'paid_out') {
            throw new RuntimeException('This deal is already paid out.');
        }

        if (! in_array($deal->status, ['funded', 'draft_submitted', 'in_hold', 'posted'], true)) {
            throw new InvalidArgumentException('This deal cannot be closed by receipt confirmation yet: the work has not reached a closable state.');
        }

        if ($deal->escrowHolds()->where('status', 'held')->exists()) {
            throw new RuntimeException('This deal still has an open escrow hold; it must close through the escrow payout flow.');
        }

        if ($deal->payouts()->whereIn('status', ['queued', 'ready'])->exists()) {
            throw new RuntimeException('This deal has unpaid escrow payouts; it must close through the escrow payout flow.');
        }

        $now = now();
        $deal->forceFill([
            'status' => 'paid_out',
            'paid_out_at' => $now,
            'payout_confirmed_at' => $now,
            'payout_confirmed_by' => $creator->id,
        ])->save();

        return $deal->refresh();
    }
}
