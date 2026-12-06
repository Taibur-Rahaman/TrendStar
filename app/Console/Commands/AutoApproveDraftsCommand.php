<?php

namespace App\Console\Commands;

use App\Domain\Deals\AutoApproveDrafts;
use Illuminate\Console\Command;

/**
 * Auto-approve drafts that passed their 48h window with no review and
 * no flag. Scheduled hourly in routes/console.php.
 */
class AutoApproveDraftsCommand extends Command
{
    protected $signature = 'trendstar:auto-approve-drafts';

    protected $description = 'Auto-approve submitted drafts that passed their 48h window with no review and no flag';

    public function handle(AutoApproveDrafts $autoApprove): int
    {
        $approved = $autoApprove->run();

        $this->info("Auto-approved {$approved} draft(s).");

        return self::SUCCESS;
    }
}
