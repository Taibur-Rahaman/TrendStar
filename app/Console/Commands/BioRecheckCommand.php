<?php

namespace App\Console\Commands;

use App\Notifications\BioRecheckDue;
use App\Services\BioCode\BioVerificationService;
use Illuminate\Console\Command;

class BioRecheckCommand extends Command
{
    protected $signature = 'trendstar:bio-recheck';

    protected $description = 'Expire stale bio codes and notify creators whose 90-day bio re-check is due.';

    public function handle(BioVerificationService $service): int
    {
        $expired = $service->expireStale();
        $this->info("Expired {$expired} stale bio code(s).");

        $notified = 0;
        foreach ($service->dueForRecheck() as $record) {
            $user = $record->creatorProfile?->user;
            if ($user) {
                $user->notify(new BioRecheckDue($record));
                $notified++;
            }
        }
        $this->info("Notified {$notified} creator(s) about a due bio re-check.");

        return self::SUCCESS;
    }
}
