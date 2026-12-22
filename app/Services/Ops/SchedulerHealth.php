<?php

namespace App\Services\Ops;

use App\Models\Payout;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WS-4 hands-off ops: the health check behind `trendstar:health-check`.
 *
 * Checks, every run:
 *  - every scheduled job's heartbeat: stale when the last success is older
 *    than its expected interval (daily jobs get 26h, hourly jobs 2h), and
 *    "never ran" when no heartbeat exists at all. A job that has never
 *    run is unhealthy on purpose: an unproven scheduler is not a healthy
 *    one (the first nightly run after deploy clears it).
 *  - failed_jobs count (the `failed_jobs` table ships with the stock jobs
 *    migration): any row is a problem.
 *  - queued-jobs backlog: more than QUEUE_BACKLOG_THRESHOLD rows waiting
 *    in `jobs` means the database queue is backed up.
 *  - error-log spikes: more than LOG_ERROR_SPIKE_THRESHOLD `ERROR` lines
 *    in storage/logs/laravel.log in the last 24h. The log path is
 *    overridable via config('trendstar.ops.health_log_path') so tests can
 *    point at a fixture (and ops at a rotated log).
 *
 * The digest (for the daily admin summary) counts, over the last 24h:
 * jobs that ran, jobs stale/never-ran, failed jobs, payouts due, payouts
 * released, new signups, and creators still waiting on the bio check
 * before their first payout.
 */
class SchedulerHealth
{
    /**
     * Every scheduled job and how often it must succeed, in hours.
     * Daily jobs get 26h of slack, hourly jobs 2h. This map is the
     * single source of truth for the scheduler inventory test: every
     * entry must be scheduled in routes/console.php, and every scheduled
     * job must be listed here.
     */
    public const EXPECTED_JOBS = [
        'trendstar:bio-recheck' => 26,
        'trendstar:reveal-reviews' => 26,
        'trendstar:auto-approve-drafts' => 2,
        'trendstar:snapshot-social-stats' => 26,
        'trendstar:token-expiry-reminders' => 26,
        'trendstar:refresh-clipping-views' => 26,
        'trendstar:clipping-hold-check' => 26,
        'trendstar:refresh-trend-scores' => 26,
        'trendstar:smart-match' => 26,
        'clipping:finalize-due' => 26,
        'payouts:release-due' => 2,
        'trendstar:release-payouts' => 2,
        'trendstar:health-check' => 26,
        'trendstar:expire-subscriptions' => 26,
    ];

    /**
     * Declared schedule per job, mirroring routes/console.php exactly
     * (display only, for the admin scheduler-health page). Keys must
     * match EXPECTED_JOBS; SchedulerInventoryTest keeps EXPECTED_JOBS
     * in lockstep with the scheduled events themselves.
     */
    public const SCHEDULE_LABELS = [
        'trendstar:bio-recheck' => 'Daily',
        'trendstar:reveal-reviews' => 'Daily',
        'trendstar:auto-approve-drafts' => 'Hourly',
        'trendstar:snapshot-social-stats' => 'Daily 02:00 Asia/Dhaka',
        'trendstar:token-expiry-reminders' => 'Daily 02:15 Asia/Dhaka',
        'trendstar:refresh-clipping-views' => 'Daily 02:30 Asia/Dhaka',
        'trendstar:clipping-hold-check' => 'Daily 02:45 Asia/Dhaka',
        'trendstar:refresh-trend-scores' => 'Daily 02:30 Asia/Dhaka',
        'trendstar:smart-match' => 'Daily 02:00 Asia/Dhaka',
        'clipping:finalize-due' => 'Daily',
        'payouts:release-due' => 'Hourly',
        'trendstar:release-payouts' => 'Hourly',
        'trendstar:health-check' => 'Daily 03:00 Asia/Dhaka',
        'trendstar:expire-subscriptions' => 'Daily 01:45 Asia/Dhaka',
    ];

    /** Error lines in the last 24h above this count as a spike. */
    public const LOG_ERROR_SPIKE_THRESHOLD = 5;

    /** Rows waiting in `jobs` above this count as a backed-up queue. */
    public const QUEUE_BACKLOG_THRESHOLD = 100;

    /**
     * E2: one display row per scheduled job for the read-only admin
     * scheduler-health page. Status rule (same thresholds as check()):
     *  - 'never':   no success and no failure heartbeat recorded;
     *  - 'failed':  the most recent heartbeat is a failure (a failure
     *               newer than the last success, or a failure with no
     *               success at all);
     *  - 'stale':   last success is at least EXPECTED_JOBS hours old
     *               (daily 26h = 24h + 2h grace, hourly 2h = 1h + 1h
     *               grace);
     *  - 'healthy': otherwise.
     * A failure older than the last success does not change the status;
     * it is still shown in the last-failure column.
     *
     * @return list<array{job: string, schedule: string, expected_hours: int,
     *   last_success_at: ?Carbon, last_failure_at: ?Carbon, last_error: ?string,
     *   status: string, status_label: string}>
     */
    public function jobRows(): array
    {
        $now = now();
        $heartbeats = SchedulerHeartbeat::all();
        $rows = [];

        foreach (self::EXPECTED_JOBS as $job => $hours) {
            $success = $heartbeats[$job]['last_success_at'] ?? null;
            $failure = $heartbeats[$job]['last_failure_at'] ?? null;

            if ($success === null && $failure === null) {
                $status = 'never';
            } elseif ($failure !== null && ($success === null || $failure->greaterThan($success))) {
                $status = 'failed';
            } elseif ($success->diffInHours($now) >= $hours) {
                $status = 'stale';
            } else {
                $status = 'healthy';
            }

            $rows[] = [
                'job' => $job,
                'schedule' => self::SCHEDULE_LABELS[$job] ?? 'Not recorded',
                'expected_hours' => $hours,
                'last_success_at' => $success,
                'last_failure_at' => $failure,
                'last_error' => $heartbeats[$job]['last_error'] ?? null,
                'status' => $status,
                'status_label' => [
                    'healthy' => 'Healthy',
                    'stale' => 'Stale',
                    'failed' => 'Failed',
                    'never' => 'Never recorded',
                ][$status],
            ];
        }

        return $rows;
    }

    /**
     * @return array{
     *   healthy: bool,
     *   problems: list<string>,
     *   jobs: list<array{job: string, expected_hours: int, last_success_at: ?string, status: string}>,
     *   failed_jobs: int,
     *   pending_jobs: int,
     *   log_errors_24h: int,
     * }
     */
    public function check(?string $logPath = null): array
    {
        $now = now();
        $heartbeats = SchedulerHeartbeat::all();
        $jobs = [];
        $problems = [];

        foreach (self::EXPECTED_JOBS as $job => $hours) {
            $last = $heartbeats[$job]['last_success_at'] ?? null;

            if ($last === null) {
                $status = 'never';
                $problems[] = "Scheduled job {$job} has never run successfully (no heartbeat).";
            } elseif ($last->diffInHours($now) >= $hours) {
                $status = 'stale';
                $problems[] = "Scheduled job {$job} is stale: last success {$last->diffForHumans($now)} (expected every {$hours}h).";
            } else {
                $status = 'ok';
            }

            $jobs[] = [
                'job' => $job,
                'expected_hours' => $hours,
                'last_success_at' => $last?->toDateTimeString(),
                'status' => $status,
            ];
        }

        $failed = $this->tableCount('failed_jobs');
        if ($failed > 0) {
            $problems[] = "{$failed} failed job(s) in failed_jobs.";
        }

        $pending = $this->tableCount('jobs');
        if ($pending > self::QUEUE_BACKLOG_THRESHOLD) {
            $problems[] = "Queue backlog: {$pending} job(s) waiting in jobs (threshold ".self::QUEUE_BACKLOG_THRESHOLD.').';
        }

        $logErrors = $this->countRecentLogErrors($logPath ?? $this->defaultLogPath());
        if ($logErrors > self::LOG_ERROR_SPIKE_THRESHOLD) {
            $problems[] = "Error-log spike: {$logErrors} ERROR lines in the last 24h (threshold ".self::LOG_ERROR_SPIKE_THRESHOLD.').';
        }

        return [
            'healthy' => $problems === [],
            'problems' => $problems,
            'jobs' => $jobs,
            'failed_jobs' => $failed,
            'pending_jobs' => $pending,
            'log_errors_24h' => $logErrors,
        ];
    }

    /**
     * @return array{
     *   jobs_ran_24h: int,
     *   jobs_stale: list<string>,
     *   failed_jobs: int,
     *   payouts_due: int,
     *   payouts_released_24h: int,
     *   new_signups_24h: int,
     *   bio_first_payout_pending: int,
     * }
     */
    public function digest(): array
    {
        $now = now();
        $since = $now->copy()->subDay();
        $heartbeats = SchedulerHeartbeat::all();

        $ran = 0;
        $stale = [];
        foreach (self::EXPECTED_JOBS as $job => $hours) {
            $last = $heartbeats[$job]['last_success_at'] ?? null;
            if ($last !== null && $last->greaterThanOrEqualTo($since)) {
                $ran++;
            } elseif ($last === null || $last->diffInHours($now) >= $hours) {
                $stale[] = $job;
            }
        }

        return [
            'jobs_ran_24h' => $ran,
            'jobs_stale' => $stale,
            'failed_jobs' => $this->tableCount('failed_jobs'),
            // Queued payouts whose hold has ended (the payout lane). The
            // deal-level in_hold -> paid_out release (PayoutRelease) runs
            // off the same hold, so counting deals too would double-count
            // the same money.
            'payouts_due' => Payout::query()
                ->where('status', 'queued')
                ->whereNotNull('hold_release_at')
                ->where('hold_release_at', '<=', $now)
                ->count(),
            'payouts_released_24h' => Payout::query()
                ->whereNotNull('paid_out_at')
                ->where('paid_out_at', '>=', $since)
                ->count(),
            'new_signups_24h' => User::query()->where('created_at', '>=', $since)->count(),
            'bio_first_payout_pending' => app(\App\Services\BioCode\BioVerificationService::class)
                ->dueForFirstPayoutCheck()->count(),
        ];
    }

    private function tableCount(string $table): int
    {
        try {
            return Schema::hasTable($table) ? (int) DB::table($table)->count() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    private function defaultLogPath(): ?string
    {
        $configured = config('trendstar.ops.health_log_path');

        return $configured ?: storage_path('logs/laravel.log');
    }

    /** Count `ERROR` log lines timestamped within the last 24h. */
    public function countRecentLogErrors(?string $path): int
    {
        if ($path === null || ! is_file($path) || ! is_readable($path)) {
            return 0;
        }

        $since = Carbon::now()->subDay();
        $count = 0;

        foreach ($this->readLinesFromEnd($path) as $line) {
            // Laravel single-line format: [2026-12-13 21:00:00] production.ERROR: ...
            if (! preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $m)) {
                continue;
            }

            try {
                $at = Carbon::createFromFormat('Y-m-d H:i:s', $m[1]);
            } catch (\Throwable) {
                continue;
            }

            if (! $at || $at->lessThan($since)) {
                continue;
            }

            if (str_contains($line, '.ERROR:')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Read a log file newest-first, stopping once lines are older than 24h.
     * The file is read in 64 KiB chunks from the end so a multi-MB log
     * does not get loaded whole; the loop stops at the first line older
     * than the window (logs are chronological).
     *
     * @return iterable<string>
     */
    private function readLinesFromEnd(string $path): iterable
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }

        $since = Carbon::now()->subDay();
        $chunkSize = 65536;
        $offset = $size;
        $buffer = '';
        $sawOldLine = false;

        try {
            while ($offset > 0 && ! $sawOldLine) {
                $read = min($chunkSize, $offset);
                $offset -= $read;
                fseek($handle, $offset);
                $chunk = fread($handle, $read);
                if ($chunk === false) {
                    break;
                }

                $buffer = $chunk.$buffer;
                $lines = explode("\n", $buffer);
                $buffer = array_shift($lines); // possibly partial first line

                foreach (array_reverse($lines) as $line) {
                    if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $m)) {
                        try {
                            $at = Carbon::createFromFormat('Y-m-d H:i:s', $m[1]);
                            if ($at && $at->lessThan($since)) {
                                $sawOldLine = true;
                                break;
                            }
                        } catch (\Throwable) {
                            // Unparseable timestamp: keep scanning.
                        }
                    }

                    yield $line;
                }
            }

            if ($buffer !== '' && ! $sawOldLine) {
                yield $buffer;
            }
        } finally {
            fclose($handle);
        }
    }
}
