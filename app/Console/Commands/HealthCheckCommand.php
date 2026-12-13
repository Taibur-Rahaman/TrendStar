<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Notifications\OpsDailyDigest;
use App\Notifications\OpsHealthAlert;
use App\Services\Ops\SchedulerHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class HealthCheckCommand extends Command
{
    protected $signature = 'trendstar:health-check';

    protected $description = 'Check scheduled-job health, failed jobs, queue backlog and error-log spikes; alert Admin on failure and send the daily ops digest.';

    public function handle(SchedulerHealth $health): int
    {
        $report = $health->check();
        $summary = $health->digest();
        $admins = Admin::query()->get();

        if ($report['healthy']) {
            $this->info('Health check OK: all '.count($report['jobs']).' scheduled jobs ran on time; '.$report['failed_jobs'].' failed job(s); '.$report['log_errors_24h'].' error-log line(s) in 24h.');
        } else {
            $this->warn('Health check found '.count($report['problems']).' problem(s):');
            foreach ($report['problems'] as $problem) {
                $this->warn(' - '.$problem);
            }
        }

        // Alert only on failure; the digest goes out every day regardless.
        if (! $report['healthy'] && $admins->isNotEmpty()) {
            Notification::send($admins, new OpsHealthAlert($report));
            $this->info('Alert sent to '.$admins->count().' admin(s).');
        }

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new OpsDailyDigest($summary));
            $this->info('Daily digest sent to '.$admins->count().' admin(s).');
        } else {
            $this->info('No admins exist; digest not sent.');
        }

        // The check itself ran successfully even when it reports problems:
        // an unhealthy system is a finding, not a failed check run.
        return self::SUCCESS;
    }
}
