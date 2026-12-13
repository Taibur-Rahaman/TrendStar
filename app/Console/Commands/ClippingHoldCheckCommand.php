<?php

namespace App\Console\Commands;

use App\Domain\Clipping\ClippingHoldCheckService;
use Illuminate\Console\Command;

class ClippingHoldCheckCommand extends Command
{
    protected $signature = 'trendstar:clipping-hold-check';

    protected $description = 'Verify finalized clipping videos still exist with views at or above the counted total; flag deletions and view drops for admin review.';

    public function handle(ClippingHoldCheckService $service): int
    {
        $result = $service->checkDue(now());

        $this->info("Clipping hold check: {$result['checked']} checked, {$result['deleted']} video(s) deleted, {$result['flagged']} flagged, {$result['skipped']} skipped.");

        return self::SUCCESS;
    }
}
