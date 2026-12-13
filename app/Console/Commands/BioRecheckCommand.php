<?php

namespace App\Console\Commands;

use App\Notifications\BioFirstPayoutCheck;
use App\Notifications\BioRecheckDue;
use App\Services\BioCode\BioVerificationService;
use Illuminate\Console\Command;

class BioRecheckCommand extends Command
{
    protected $signature = 'trendstar:bio-recheck';

    protected $description = 'Expire stale bio codes, notify creators whose 90-day bio re-check is due, and notify creators whose first payout is coming up without a passed bio check.';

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

        // WS-4 (G34): before-first-payout check — same daily schedule,
        // same service family, no verification logic rebuilt.
        $firstPayout = 0;
        foreach ($service->dueForFirstPayoutCheck() as $user) {
            $user->notify(new BioFirstPayoutCheck);
            $firstPayout++;
        }
        $this->info("Notified {$firstPayout} creator(s) about the bio check before their first payout.");

        return self::SUCCESS;
    }
}
