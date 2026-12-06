<?php

namespace App\Notifications;

use App\Models\BioVerification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BioRecheckDue extends Notification
{
    use Queueable;

    public function __construct(
        public readonly BioVerification $verification,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'bio_recheck_due',
            'bio_verification_id' => $this->verification->id,
            'platform' => $this->verification->platform,
            'handle' => $this->verification->handle,
            'recheck_due_at' => $this->verification->recheck_due_at?->toDateTimeString(),
            'url' => route('creator.bio.index'),
        ];
    }
}
