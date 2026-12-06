<?php

namespace App\Notifications;

use App\Models\CrmIssue;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CrmIssueStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly CrmIssue $issue,
        public readonly string $from,
        public readonly string $to,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'crm_issue_status',
            'issue_id' => $this->issue->id,
            'title' => $this->issue->title,
            'from' => $this->from,
            'to' => $this->to,
            'url' => route('brand.crm.show', $this->issue),
        ];
    }
}
