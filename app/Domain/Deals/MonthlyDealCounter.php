<?php

namespace App\Domain\Deals;

use App\Models\Deal;
use Carbon\CarbonInterface;

/**
 * Which completed deal of the calendar month is this for the creator?
 * Feeds CommissionCalculator::split() so cashback starts at deal #2.
 * The counter resets every calendar month in the business timezone.
 */
final class MonthlyDealCounter
{
    public static function nextNumberFor(int $creatorUserId, CarbonInterface $approvedAt): int
    {
        [$start, $end] = DealTimeline::monthWindow($approvedAt);

        $done = Deal::query()
            ->where('creator_user_id', $creatorUserId)
            ->whereNotNull('approved_at')
            ->whereBetween('approved_at', [$start, $end])
            ->count();

        return $done + 1;
    }
}
