<?php

namespace App\Services\Disputes;

use App\Domain\Disputes\DisputeWindow;
use App\Models\Admin;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Notifications\DisputeStatusChanged;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class DisputeService
{
    public function open(Deal $deal, User $raiser, string $reason, string $description): Dispute
    {
        $holdDays = (int) config('trendstar.payout_hold_days', 7);

        if (! DisputeWindow::canOpen($deal->approved_at, null, $holdDays)) {
            throw new InvalidArgumentException(DisputeWindow::reason($deal->approved_at, null, $holdDays));
        }

        if (! in_array($reason, Dispute::REASONS, true)) {
            throw new InvalidArgumentException("Unknown dispute reason: {$reason}");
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
     */
    public function resolve(Dispute $dispute, Admin $admin, string $outcome, ?string $resolution = null, ?int $refundAmountMinor = null): Dispute
    {
        $allowed = ['resolved_refund', 'resolved_release', 'resolved_replacement', 'closed'];
        if (! in_array($outcome, $allowed, true)) {
            throw new InvalidArgumentException("Unknown dispute outcome: {$outcome}");
        }

        if ($dispute->status === 'closed') {
            throw new InvalidArgumentException('This dispute is already closed.');
        }

        if ($outcome === 'resolved_replacement') {
            $deal = $dispute->deal;
            if (! $this->isGuaranteeCovered($deal)) {
                throw new InvalidArgumentException('A replacement is Guarantee-only: it applies to the first deal of this brand and creator pair.');
            }
        }

        if ($outcome === 'resolved_refund' && $refundAmountMinor !== null && $refundAmountMinor < 0) {
            throw new InvalidArgumentException('A refund amount cannot be negative.');
        }

        $from = $dispute->status;
        $dispute->forceFill([
            'status' => $outcome,
            'resolution' => $resolution,
            'refund_amount_minor' => $outcome === 'resolved_refund' ? $refundAmountMinor : $dispute->refund_amount_minor,
            'resolved_by_admin_id' => $admin->id,
            'resolved_at' => now(),
        ])->save();

        $dispute = $dispute->refresh();

        $recipients = collect([
            User::find($dispute->deal->brand_user_id),
            User::find($dispute->deal->creator_user_id),
        ])->filter();
        Notification::send($recipients, new DisputeStatusChanged($dispute, $from, $outcome));

        return $dispute;
    }
}
