<?php

namespace App\Console\Commands;

use App\Domain\Clipping\ClippingViewRefreshService;
use Illuminate\Console\Command;

class RefreshClippingViewsCommand extends Command
{
    protected $signature = 'trendstar:refresh-clipping-views';

    protected $description = 'Fetch current views for posted clipping deals with a resolved video ID and record them as API snapshots.';

    public function handle(ClippingViewRefreshService $service): int
    {
        $result = $service->refreshDue(now());

        $this->info("Clipping views: {$result['checked']} checked, {$result['recorded']} recorded, {$result['skipped']} skipped.");

        return self::SUCCESS;
    }
}
