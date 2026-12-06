<?php

namespace App\Console\Commands;

use App\Domain\Clipping\ClippingDealService;
use Illuminate\Console\Command;

class FinalizeClippingDue extends Command
{
    protected $signature = 'clipping:finalize-due';

    protected $description = 'Finalize clipping deals whose 30-day view window has ended';

    public function handle(ClippingDealService $service): int
    {
        $due = ClippingDealService::dueForFinalize(now());
        $finalized = 0;

        foreach ($due as $clipping) {
            if ($service->finalize($clipping, now()) !== null) {
                $finalized++;
            }
        }

        $this->info("Finalized {$finalized} of {$due->count()} due clipping deal(s).");

        return self::SUCCESS;
    }
}
