<?php

namespace App\Domain\Payments;

use App\Enums\PayoutMethod;
use App\Models\Deal;
use App\Models\User;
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
     * after the payout has happened.
     */
    public function selectMethod(Deal $deal, PayoutMethod $method, string $channel, array $details = []): Deal
    {
        // Eager-load the campaign up front: strict mode forbids lazy-loading it later.
        $deal->loadMissing('campaign');

        if ($deal->paid_out_at !== null || $deal->payout_confirmed_at !== null || $deal->status === 'paid_out') {
            throw new RuntimeException('The payout method cannot be changed after payout.');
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
     */
    public function confirmReceipt(Deal $deal, User $creator): Deal
    {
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
