<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

// Daily bio-code maintenance: expire stale codes, notify 90-day re-checks.
Schedule::command('trendstar:bio-recheck')->daily();

// Lane C: reveal blind reviews past the 14-day window (daily).
Schedule::command('trendstar:reveal-reviews')->daily();

// Lane J: auto-approve unflagged drafts past the 48h window (hourly).
Schedule::command('trendstar:auto-approve-drafts')->hourly();

// Lane K nightly jobs (Asia/Dhaka business timezone).
Schedule::command('trendstar:snapshot-social-stats')->dailyAt('02:00')->timezone('Asia/Dhaka');
Schedule::command('trendstar:token-expiry-reminders')->dailyAt('02:15')->timezone('Asia/Dhaka');
// Facebook view fetch (DESIGN.md §8.7): refresh posted clipping deals'
// resolved videos daily, after the 02:00 account snapshot.
Schedule::command('trendstar:refresh-clipping-views')->dailyAt('02:30')->timezone('Asia/Dhaka');
Schedule::command('trendstar:refresh-trend-scores')->dailyAt('02:30')->timezone('Asia/Dhaka');

// Lane F: finalize clipping deals whose 30-day window ended (daily),
// release payouts whose 7-day hold ended (hourly).
Schedule::command('clipping:finalize-due')->daily();
Schedule::command('payouts:release-due')->hourly();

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
 * Lane C scheduled hooks (suggested schedule in comments; wire up in the
 * scheduler when the app is deployed):
 *   trendstar:auto-approve-drafts  — every hour
 *   trendstar:release-payouts      — every hour
 *   trendstar:reveal-reviews       — daily (scheduled above)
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
Schedule::command('trendstar:smart-match')->dailyAt('02:00')->timezone('Asia/Dhaka');
