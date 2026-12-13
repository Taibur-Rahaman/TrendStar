<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * WS-4 hands-off ops: the daily ops digest for Admin, sent every day by
 * `trendstar:health-check` whether or not anything is wrong.
 *
 * Channels are the existing ones: mail via the configured mailer (live is
 * log-mode until SMTP is configured — G25, Sir-only) + the database
 * channel, which surfaces on the admin dashboard "System notices" panel.
 */
class OpsDailyDigest extends Notification
{
    use Queueable;

    /** @param array{jobs_ran_24h: int, jobs_stale: list<string>, failed_jobs: int, payouts_due: int, payouts_released_24h: int, new_signups_24h: int, bio_first_payout_pending: int} $summary */
    public function __construct(
        public readonly array $summary,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->summary;
        $stale = $s['jobs_stale'] === [] ? 'none' : implode(', ', $s['jobs_stale']);

        return (new MailMessage)
            ->subject('TrendStar daily ops digest')
            ->line("Scheduled jobs ran in the last 24h: {$s['jobs_ran_24h']}.")
            ->line("Stale or never-ran jobs: {$stale}.")
            ->line("Failed jobs: {$s['failed_jobs']}.")
            ->line("Payouts due (hold ended, still queued): {$s['payouts_due']}.")
            ->line("Payouts released in the last 24h: {$s['payouts_released_24h']}.")
            ->line("New signups in the last 24h: {$s['new_signups_24h']}.")
            ->line("Creators waiting on the bio check before their first payout: {$s['bio_first_payout_pending']}.")
            ->action('Open admin dashboard', route('admin.dashboard'));
    }

    public function toArray(object $notifiable): array
    {
        $s = $this->summary;

        return [
            'type' => 'ops_daily_digest',
            'message' => "Daily digest: {$s['jobs_ran_24h']} job(s) ran, ".count($s['jobs_stale'])." stale, {$s['payouts_due']} payout(s) due, {$s['new_signups_24h']} new signup(s).",
            'summary' => $s,
            'url' => route('admin.dashboard'),
        ];
    }
}
