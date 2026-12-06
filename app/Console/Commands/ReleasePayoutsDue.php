<?php

namespace App\Console\Commands;

use App\Domain\Deals\PayoutRelease;
use Illuminate\Console\Command;

class ReleasePayoutsDue extends Command
{
    protected $signature = 'payouts:release-due';

    protected $description = 'Release payouts whose 7-day hold has ended (blocked deals stay in hold)';

    public function handle(): int
    {
        $released = PayoutRelease::releaseDue(now());

        $this->info("Released {$released->count()} payout(s).");

        return self::SUCCESS;
    }
}
