<?php

use App\Models\Admin;
use App\Services\Ops\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

/*
 * WS-4 hands-off ops: every scheduled job records a heartbeat
 * (scheduled_job_heartbeats) via ->onSuccess()/->onFailure(), so the
 * daily `trendstar:health-check` can tell a dead scheduler from a
 * healthy one. The heartbeat write never throws (see
 * SchedulerHeartbeat) — a missing table or dead database must not
 * break a scheduled job. The full inventory lives in
 * SchedulerHealth::EXPECTED_JOBS; every job listed there must be
 * scheduled here, and vice versa (see SchedulerInventoryTest).
 */
$track = fn (Event $event, string $job) => $event
    ->onSuccess(fn () => SchedulerHeartbeat::recordSuccess($job))
    ->onFailure(fn () => SchedulerHeartbeat::recordFailure($job, 'command exited non-zero'));

// Daily bio-code maintenance: expire stale codes, notify 90-day re-checks
// + creators whose first payout is coming up without a passed bio check.
$track(Schedule::command('trendstar:bio-recheck')->daily(), 'trendstar:bio-recheck');

// Lane C: reveal blind reviews past the 14-day window (daily).
$track(Schedule::command('trendstar:reveal-reviews')->daily(), 'trendstar:reveal-reviews');

// Lane J: auto-approve unflagged drafts past the 48h window (hourly).
$track(Schedule::command('trendstar:auto-approve-drafts')->hourly(), 'trendstar:auto-approve-drafts');

// Lane K nightly jobs (Asia/Dhaka business timezone).
$track(Schedule::command('trendstar:snapshot-social-stats')->dailyAt('02:00')->timezone('Asia/Dhaka'), 'trendstar:snapshot-social-stats');
$track(Schedule::command('trendstar:token-expiry-reminders')->dailyAt('02:15')->timezone('Asia/Dhaka'), 'trendstar:token-expiry-reminders');
// Facebook view fetch (DESIGN.md §8.7): refresh posted clipping deals'
// resolved videos daily, after the 02:00 account snapshot.
$track(Schedule::command('trendstar:refresh-clipping-views')->dailyAt('02:30')->timezone('Asia/Dhaka'), 'trendstar:refresh-clipping-views');
// WS-5A (G8): daily hold-check for finalized clipping deals, after the
// 02:30 view refresh — the video must still exist with views >= counted
// before the 7-day hold releases its payout.
$track(Schedule::command('trendstar:clipping-hold-check')->dailyAt('02:45')->timezone('Asia/Dhaka'), 'trendstar:clipping-hold-check');
$track(Schedule::command('trendstar:refresh-trend-scores')->dailyAt('02:30')->timezone('Asia/Dhaka'), 'trendstar:refresh-trend-scores');

// Lane F: finalize clipping deals whose 30-day window ended (daily),
// release payouts whose 7-day hold ended (hourly).
$track(Schedule::command('clipping:finalize-due')->daily(), 'clipping:finalize-due');
$track(Schedule::command('payouts:release-due')->hourly(), 'payouts:release-due');

// WS-4 (G16): the escrow-hold release had NO schedule. `payouts:release-due`
// (hourly, above) only flips deals in_hold -> paid_out; the escrow holds
// themselves (held -> released) and queued payouts (queued -> ready) are
// released by EscrowService::releaseDue(), which only ran via this command
// by hand or from the admin "release due" button. Schedule it hourly —
// the same call the admin action makes — so the 7-day hold actually
// releases on its own.
$track(Schedule::command('trendstar:release-payouts')->hourly(), 'trendstar:release-payouts');

// WS-3 (G4): subscription expiry owns its own daily command, before the
// 02:00 Smart Match run — it no longer piggy-backs on SmartMatchRunner,
// so a failure here is visible on its own heartbeat and cannot take
// Smart Match scoring down with it.
$track(Schedule::command('trendstar:expire-subscriptions')->dailyAt('01:45')->timezone('Asia/Dhaka'), 'trendstar:expire-subscriptions');

// WS-4 (G26): daily health check + digest, after the nightly jobs
// (02:00-02:30) so the digest covers them. Alerts Admin on failure;
// the digest goes out every day regardless.
$track(Schedule::command('trendstar:health-check')->dailyAt('03:00')->timezone('Asia/Dhaka'), 'trendstar:health-check');

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/*
 * Create an admin without ever writing a password into code or seeders:
 *   php artisan trendstar:make-admin
 *   php artisan trendstar:make-admin --super   (super admin: may manage admin accounts)
 */
Artisan::command('trendstar:make-admin {email?} {--name=} {--super}', function () {
    $email = mb_strtolower($this->argument('email') ?: text('Admin email', required: true));
    $name = $this->option('name') ?: text('Admin name', default: 'TrendStar Admin');
    $secret = password('Password (min 12 characters)', required: true);

    $v = Validator::make(compact('email', 'secret'), [
        'email' => ['email', 'unique:admins,email'],
        'secret' => ['min:12'],
    ]);
    if ($v->fails()) {
        foreach ($v->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    Admin::create(['name' => $name, 'email' => $email, 'password' => $secret, 'is_super' => (bool) $this->option('super')]);
    $this->info("Admin {$email} created".($this->option('super') ? ' (super admin)' : '').'. Sign in at /admin/login');

    return 0;
})->purpose('Create a TrendStar admin account');

/*
 * Lane C scheduled hooks (all wired into the scheduler above):
 *   trendstar:auto-approve-drafts  — every hour
 *   trendstar:release-payouts      — every hour (WS-4: was hand-run only)
 *   trendstar:reveal-reviews       — daily
 */
use App\Domain\Deals\DraftService;
use App\Domain\Deals\ReviewService;
use App\Domain\Payments\EscrowService;

Artisan::command('trendstar:auto-approve-drafts', function (DraftService $drafts) {
    $count = $drafts->autoApproveDue();
    $this->info("Auto-approved {$count} draft(s).");

    return 0;
})->purpose('Auto-approve unflagged drafts past the 48h window');

Artisan::command('trendstar:release-payouts', function (EscrowService $escrow) {
    [$holds, $payouts] = $escrow->releaseDue();
    $this->info("Released {$holds} escrow hold(s) and {$payouts} payout(s).");

    return 0;
})->purpose('Release expired 7-day payout holds');

Artisan::command('trendstar:reveal-reviews', function (ReviewService $reviews) {
    $count = $reviews->revealDue();
    $this->info("Revealed {$count} review(s).");

    return 0;
})->purpose('Reveal blind reviews past the reveal deadline');

/*
 * Smart Match: local rule-based scoring, runs nightly at 02:00 Asia/Dhaka
 * (20:00 UTC). No third-party AI API is called; an LLM stays an optional
 * future upgrade and the default stays local at ৳0.
 */
$track(Schedule::command('trendstar:smart-match')->dailyAt('02:00')->timezone('Asia/Dhaka'), 'trendstar:smart-match');
