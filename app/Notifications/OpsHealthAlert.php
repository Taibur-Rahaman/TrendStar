<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * WS-4 hands-off ops: scheduler / queue / log failure alert for Admin.
 *
 * Channels are the existing ones: mail via the configured mailer (live is
 * log-mode until SMTP is configured — G25, Sir-only) + the database
 * channel, which surfaces on the admin dashboard "System notices" panel.
 * No new channel is invented.
 */
class OpsHealthAlert extends Notification
{
    use Queueable;

    /** @param array{healthy: bool, problems: list<string>, failed_jobs: int, log_errors_24h: int} $report */
    public function __construct(
        public readonly array $report,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->report['problems']);

        $mail = (new MailMessage)
            ->subject("TrendStar ops alert: {$count} problem(s) need attention")
            ->line("The daily health check found {$count} problem(s):");

        foreach ($this->report['problems'] as $problem) {
            $mail->line('• '.$problem);
        }

        return $mail
            ->line("Failed jobs: {$this->report['failed_jobs']}. Error-log lines (24h): {$this->report['log_errors_24h']}.")
            ->action('Open admin dashboard', route('admin.dashboard'))
            ->line('Check the scheduler on the server if jobs report stale or never-ran.');
    }

    public function toArray(object $notifiable): array
    {
        $count = count($this->report['problems']);

        return [
            'type' => 'ops_health_alert',
            'message' => "Ops alert: {$count} problem(s) — ".implode('; ', array_slice($this->report['problems'], 0, 2)),
            'problems' => $this->report['problems'],
            'url' => route('admin.dashboard'),
        ];
    }
}
