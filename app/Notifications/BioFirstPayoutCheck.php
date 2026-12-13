<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * WS-4 hands-off ops: bio check before a creator's first payout.
 *
 * Sent by the daily `trendstar:bio-recheck` job to creators who have
 * money about to move (a queued/ready payout) but have never had a bio
 * verification pass. Database channel only — the same channel the
 * 90-day re-check reminder (BioRecheckDue) uses; the creator reads it
 * in Settings → Notifications. This notifies; it does not block the
 * payout release (a blocking gate is a separate owner decision).
 */
class BioFirstPayoutCheck extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'bio_first_payout_check',
            'message' => 'Verify your bio before your first payout.',
            'url' => route('creator.bio.index'),
        ];
    }
}
