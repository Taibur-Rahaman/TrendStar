<?php

namespace App\Console\Commands;

use App\Domain\Subscriptions\SubscriptionService;
use Illuminate\Console\Command;

/**
 * WS-3 G4: subscription expiry owns its own daily command instead of
 * piggy-backing on the nightly Smart Match run. Scheduled daily at 01:45
 * Asia/Dhaka in routes/console.php, before Smart Match (02:00), with its
 * own scheduler heartbeat so a failure is visible on its own.
 */
class ExpireSubscriptionsCommand extends Command
{
    protected $signature = 'trendstar:expire-subscriptions';

    protected $description = 'Mark subscriptions past their end date as expired';

    public function handle(SubscriptionService $subscriptions): int
    {
        $count = $subscriptions->expireEnded();
        $this->info("Expired {$count} subscription(s).");

        return 0;
    }
}
