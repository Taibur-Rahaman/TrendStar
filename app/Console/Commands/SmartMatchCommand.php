<?php

namespace App\Console\Commands;

use App\Domain\SmartMatch\SmartMatchRunner;
use App\Models\User;
use Illuminate\Console\Command;

/** Compute Smart Match scores (local scoring, no external calls). */
class SmartMatchCommand extends Command
{
    protected $signature = 'trendstar:smart-match {--sponsor= : Sponsor user ID to score (all Sponsor Premium members when omitted)}';

    protected $description = 'Compute Smart Match scores for Sponsor Premium members';

    public function handle(SmartMatchRunner $runner): int
    {
        $sponsorId = $this->option('sponsor');
        $sponsor = $sponsorId !== null ? User::find((int) $sponsorId) : null;

        if ($sponsorId !== null && $sponsor === null) {
            $this->error("No sponsor found with ID {$sponsorId}.");

            return 1;
        }

        $stored = $runner->run($sponsor);

        $this->info("Smart Match scores updated: {$stored}");

        return 0;
    }
}
