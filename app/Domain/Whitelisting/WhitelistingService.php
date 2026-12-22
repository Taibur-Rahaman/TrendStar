<?php

namespace App\Domain\Whitelisting;

use App\Models\Deal;
use App\Models\WhitelistingLicense;
use App\Support\DeadlockRetry;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Whitelisting (1-click, CORE): a brand pays to run the creator's
 * content as a Partnership Ad on a platform.
 *
 * Requested in order — platform, duration (30/60 days), exclusivity —
 * then activate() is the 1-click step that starts the clock:
 * expiry = activation + duration. The fee is part of the deal amount,
 * so the 30% platform cut applies to it.
 *
 * Real Partnership Ad creation in Meta is NOT built here: it needs live
 * Meta credentials and the creator's ad-account permission.
 */
final class WhitelistingService
{
    /** Fee for a licence, in minor units: 40% of the deal base per 30 days by default. */
    public function feeFor(int $dealBaseMinor, int $durationDays): int
    {
        $this->assertDuration($durationDays);

        $percent = (int) config('trendstar.whitelisting.fee_percent_per_30_days');

        return intdiv($dealBaseMinor * $percent * $durationDays, 100 * 30);
    }

    public function request(Deal $deal, string $platform, int $durationDays, bool $exclusive = false): WhitelistingLicense
    {
        if (! in_array($platform, config('trendstar.whitelisting.platforms'), true)) {
            throw new InvalidArgumentException("Unsupported whitelisting platform: {$platform}.");
        }
        $this->assertDuration($durationDays);

        return WhitelistingLicense::create([
            'deal_id' => $deal->id,
            'brand_user_id' => $deal->brand_user_id,
            'creator_user_id' => $deal->creator_user_id,
            'platform' => $platform,
            'duration_days' => $durationDays,
            'is_exclusive' => $exclusive,
            'fee_minor' => $this->feeFor((int) $deal->amount_minor, $durationDays),
            'status' => 'requested',
        ]);
    }

    /** The 1-click step: starts the licence clock. */
    public function activate(WhitelistingLicense $license, ?CarbonInterface $at = null): WhitelistingLicense
    {
        return DeadlockRetry::transaction(function () use ($license, $at) {
            // Lock + re-read: only a requested licence can be
            // activated — a simultaneous double-activate serialises
            // and the loser refuses instead of resetting the clock
            // and extending the licence by a full duration.
            WhitelistingLicense::query()->whereKey($license->id)->lockForUpdate()->firstOrFail();
            $license->refresh();

            if ($license->status !== 'requested') {
                throw new InvalidArgumentException('This licence was already activated.');
            }

            $now = $at ?? now();

            $license->forceFill([
                'status' => 'active',
                'activated_at' => $now,
                'expires_at' => $now->copy()->addDays($license->duration_days),
            ])->save();

            return $license->refresh();
        });
    }

    private function assertDuration(int $durationDays): void
    {
        if (! in_array($durationDays, config('trendstar.whitelisting.durations_days'), true)) {
            throw new InvalidArgumentException('Whitelisting duration must be 30 or 60 days.');
        }
    }
}
