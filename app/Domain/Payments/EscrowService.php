<?php

namespace App\Domain\Payments;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Domain\Money\CommissionCalculator;
use App\Models\Deal;
use App\Models\DealMilestone;
use App\Models\EscrowHold;
use App\Models\Payout;
use App\Models\WalletLedgerEntry;
use InvalidArgumentException;

/** Group C owns escrow funding, 30%/cashback counting, milestones, disputes, payouts. */
final class EscrowService
{
    public function __construct(private readonly CommissionCalculator $calculator) {}

    /** Brand funds the deal: stub charge, escrow hold(s), ledger entry. */
    public function fund(Deal $deal, string $gateway = 'sslcommerz'): Deal
    {
        if ($deal->status !== 'awaiting_escrow') {
            throw new InvalidArgumentException('Only an unfunded deal can be funded.');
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

    /** Release every expired hold/payout. Returns [holds, payouts] counts. */
    public function releaseDue(): array
    {
        $now = now();
        $holds = 0;
        foreach (EscrowHold::query()->where('status', 'held')->whereNotNull('release_at')->where('release_at', '<=', $now)->get() as $hold) {
            $hold->forceFill(['status' => 'released', 'released_at' => $now])->save();
            $holds++;
        }
        $payouts = 0;
        foreach (Payout::query()->where('status', 'queued')->whereNotNull('hold_release_at')->where('hold_release_at', '<=', $now)->get() as $payout) {
            $payout->forceFill(['status' => 'ready', 'released_at' => $now])->save();
            if ($payout->deal_milestone_id) {
                DealMilestone::query()->whereKey($payout->deal_milestone_id)->update(['status' => 'released', 'released_at' => $now]);
            }
            $payouts++;
        }

        return [$holds, $payouts];
    }

    /** Creator confirms receipt: payout paid out, deal paid_out when all payouts are done, ledger credited. */
    public function confirmReceipt(Payout $payout): Payout
    {
        if (! $payout->isReleasable()) {
            throw new InvalidArgumentException('This payout is still on hold.');
        }
        $payout->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();
        if ($payout->deal_milestone_id) {
            DealMilestone::query()->whereKey($payout->deal_milestone_id)->update(['status' => 'paid_out']);
        }

        WalletLedgerEntry::record($payout->user, 'payout_received', (int) $payout->amount_minor, $payout->deal);

        $deal = $payout->deal;
        if ($deal->payouts()->where('status', '!=', 'paid_out')->doesntExist()) {
            $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();

            // MERGE (Lane G INTEGRATION §7): terminal state — record the
            // completed deal on the referral ledger (idempotent).
            app(\App\Domain\Referral\ReferralLedgerService::class)->recordCompletedDeal($deal);
        }

        return $payout->fresh();
    }
}
