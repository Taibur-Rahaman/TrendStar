<?php

namespace App\Domain\Deals;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Time rules for escrow-lite deals (trendstar-plan.md):
 *  - Brand reviews a submitted draft within 72 hours.
 *  - A draft with no flags auto-approves after 48 hours without a response.
 *  - After approval the payout is held for 7 days, then released.
 */
final class DealTimeline
{
    public static function draftReviewDueAt(CarbonInterface $submittedAt): CarbonImmutable
    {
        return CarbonImmutable::instance($submittedAt)->addHours((int) config('trendstar.draft_review_hours'));
    }

    public static function autoApproveAt(CarbonInterface $submittedAt): CarbonImmutable
    {
        return CarbonImmutable::instance($submittedAt)->addHours((int) config('trendstar.draft_auto_approve_hours'));
    }

    public static function payoutReleaseAt(CarbonInterface $approvedAt): CarbonImmutable
    {
        return CarbonImmutable::instance($approvedAt)->addDays((int) config('trendstar.payout_hold_days'));
    }

    /** First and last instant of the calendar month that contains $at, in the business timezone, returned in UTC. */
    public static function monthWindow(CarbonInterface $at): array
    {
        $local = CarbonImmutable::instance($at)->setTimezone(config('trendstar.business_timezone'));

        return [
            $local->startOfMonth()->utc(),
            $local->endOfMonth()->utc(),
        ];
    }
}
