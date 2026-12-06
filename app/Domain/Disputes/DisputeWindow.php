<?php

namespace App\Domain\Disputes;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Disputes live inside the 7-day payout hold only (locked). A dispute may
 * be opened once the deal is approved (hold starts) and until the hold
 * releases (approved_at + hold days). After the release instant the
 * dispute action is closed. Pure domain: the hold length is a parameter
 * (default 7, the locked value); callers pass the config value.
 */
final class DisputeWindow
{
    public const DEFAULT_HOLD_DAYS = 7;

    public static function holdReleaseAt(CarbonInterface $approvedAt, int $holdDays = self::DEFAULT_HOLD_DAYS): CarbonImmutable
    {
        return CarbonImmutable::instance($approvedAt)->addDays($holdDays);
    }

    public static function canOpen(?CarbonInterface $approvedAt, ?CarbonInterface $now = null, int $holdDays = self::DEFAULT_HOLD_DAYS): bool
    {
        if ($approvedAt === null) {
            return false;
        }

        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        return $now->greaterThanOrEqualTo(CarbonImmutable::instance($approvedAt))
            && $now->lessThanOrEqualTo(self::holdReleaseAt($approvedAt, $holdDays));
    }

    public static function isAfterHold(?CarbonInterface $approvedAt, ?CarbonInterface $now = null, int $holdDays = self::DEFAULT_HOLD_DAYS): bool
    {
        if ($approvedAt === null) {
            return false;
        }

        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        return $now->greaterThan(self::holdReleaseAt($approvedAt, $holdDays));
    }

    public static function reason(?CarbonInterface $approvedAt, ?CarbonInterface $now = null, int $holdDays = self::DEFAULT_HOLD_DAYS): string
    {
        if ($approvedAt === null) {
            return 'The deal has not been approved yet, so the hold has not started.';
        }

        if (self::isAfterHold($approvedAt, $now, $holdDays)) {
            return 'The 7-day hold has ended, so disputes are closed for this deal.';
        }

        return 'Disputes can be opened inside the 7-day hold.';
    }
}
