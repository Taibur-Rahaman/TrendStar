<?php

namespace App\Console\Commands;

use App\Domain\Social\NightlySnapshotService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SnapshotSocialStatsCommand extends Command
{
    protected $signature = 'trendstar:snapshot-social-stats {--date= : Snapshot date (Y-m-d), defaults to today}';

    protected $description = 'Take the nightly snapshot of connected social accounts (one per account per day).';

    public function handle(NightlySnapshotService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : null;

        $result = $service->snapshotAll($date);

        $this->info("Social snapshots: {$result['created']} created, {$result['skipped']} skipped, {$result['expired']} expired.");

        return self::SUCCESS;
    }
}
