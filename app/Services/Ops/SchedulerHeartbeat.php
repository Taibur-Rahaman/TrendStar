<?php

namespace App\Services\Ops;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * WS-4 hands-off ops: scheduler heartbeats.
 *
 * One row per scheduled job in `scheduled_job_heartbeats`. Every scheduled
 * event in routes/console.php records success/failure here via
 * ->onSuccess()/->onFailure(). The writes NEVER throw: if the table does
 * not exist yet (migrations 101+102 are still unrun on live, so 103 may
 * lag too) or the database is unreachable, the scheduler must keep running
 * — the health check then reports the job as never-ran, which is the
 * honest signal.
 */
class SchedulerHeartbeat
{
    public static function recordSuccess(string $job): void
    {
        self::write($job, ['last_success_at' => now()]);
    }

    public static function recordFailure(string $job, ?string $error = null): void
    {
        self::write($job, [
            'last_failure_at' => now(),
            'last_error' => $error ? mb_substr($error, 0, 1000) : null,
        ]);
    }

    public static function lastSuccess(string $job): ?Carbon
    {
        try {
            if (! Schema::hasTable('scheduled_job_heartbeats')) {
                return null;
            }

            $at = DB::table('scheduled_job_heartbeats')->where('job', $job)->value('last_success_at');

            return $at ? Carbon::parse($at) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, array{last_success_at: ?Carbon, last_failure_at: ?Carbon, last_error: ?string}> keyed by job */
    public static function all(): array
    {
        try {
            if (! Schema::hasTable('scheduled_job_heartbeats')) {
                return [];
            }

            $rows = DB::table('scheduled_job_heartbeats')->get(['job', 'last_success_at', 'last_failure_at', 'last_error']);
            $out = [];
            foreach ($rows as $row) {
                $out[$row->job] = [
                    'last_success_at' => $row->last_success_at ? Carbon::parse($row->last_success_at) : null,
                    'last_failure_at' => $row->last_failure_at ? Carbon::parse($row->last_failure_at) : null,
                    'last_error' => $row->last_error ?? null,
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    private static function write(string $job, array $values): void
    {
        try {
            if (! Schema::hasTable('scheduled_job_heartbeats')) {
                return;
            }

            DB::table('scheduled_job_heartbeats')->updateOrInsert(
                ['job' => $job],
                array_merge($values, ['updated_at' => now()])
            );
        } catch (Throwable) {
            // Heartbeat storage must never break a scheduled job.
        }
    }
}
