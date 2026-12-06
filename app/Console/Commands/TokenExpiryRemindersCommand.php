<?php

namespace App\Console\Commands;

use App\Domain\Social\OAuthConnectService;
use Illuminate\Console\Command;

class TokenExpiryRemindersCommand extends Command
{
    protected $signature = 'trendstar:token-expiry-reminders';

    protected $description = 'List connected social accounts whose token expires within 7 days (for scheduler log / admin review; no notification channel yet).';

    public function handle(OAuthConnectService $service): int
    {
        $accounts = $service->expiringSoon();

        if ($accounts->isEmpty()) {
            $this->info('No social tokens expiring within 7 days.');

            return self::SUCCESS;
        }

        foreach ($accounts as $account) {
            $this->line(sprintf(
                '%s (%s) — %s token expires %s',
                $account->user?->email ?? 'unknown user',
                $account->user?->name ?? '',
                $account->platform->label(),
                $account->token_expires_at?->toDateString(),
            ));
        }

        $this->info("{$accounts->count()} social token(s) expiring within 7 days.");

        return self::SUCCESS;
    }
}
