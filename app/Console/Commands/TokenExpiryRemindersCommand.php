<?php

namespace App\Console\Commands;

use App\Domain\Social\OAuthConnectService;
use Illuminate\Console\Command;

class TokenExpiryRemindersCommand extends Command
{
    protected $signature = 'trendstar:token-expiry-reminders';

    protected $description = 'List connected social accounts whose token expires within 7 days, plus accounts whose connection broke and need a reconnect (for scheduler log / admin review; no notification channel yet).';

    public function handle(OAuthConnectService $service): int
    {
        $accounts = $service->expiringSoon();
        $needsReconnect = $service->needsReconnect();

        if ($accounts->isEmpty() && $needsReconnect->isEmpty()) {
            $this->info('No social tokens expiring within 7 days and none need reconnect.');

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

        if ($accounts->isNotEmpty()) {
            $this->info("{$accounts->count()} social token(s) expiring within 7 days.");
        }

        foreach ($needsReconnect as $account) {
            $reason = $account->status === 'expired'
                ? 'token expired'
                : 'connection broke (error '.($account->last_error_code ?? 'unknown').')';

            $this->line(sprintf(
                '%s (%s) — %s needs reconnect: %s',
                $account->user?->email ?? 'unknown user',
                $account->user?->name ?? '',
                $account->platform->label(),
                $reason,
            ));
        }

        if ($needsReconnect->isNotEmpty()) {
            $this->info("{$needsReconnect->count()} social account(s) need reconnect.");
        }

        return self::SUCCESS;
    }
}
