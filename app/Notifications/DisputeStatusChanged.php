<?php

namespace App\Notifications;

use App\Models\Dispute;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DisputeStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Dispute $dispute,
        public readonly string $from,
        public readonly string $to,
    ) {}

    public function via(object $notifiable): array
    {
        // Users can switch this update off on the Settings page; admins and other notifiables always receive it.
        if ($notifiable instanceof \App\Models\User && ! $notifiable->wantsNotification('dispute_updates')) {
            return [];
        }

        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'dispute_status',
            'dispute_id' => $this->dispute->id,
            'deal_id' => $this->dispute->deal_id,
            'from' => $this->from,
            'to' => $this->to,
            'url' => route('brand.disputes.show', $this->dispute),
        ];
    }
}
