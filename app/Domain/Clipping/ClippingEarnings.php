<?php

namespace App\Domain\Clipping;

use App\Models\ClippingDeal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Clipping view counting + earnings. Snapshots hold CUMULATIVE view totals,
 * so the counted views are the latest snapshot's total inside the window.
 *
 * Window: [posted_at, posted_at + window days] (default 30 days).
 *  - Snapshots read before the post are ignored.
 *  - Snapshots read after the window ends are recorded but never counted.
 *  - If the video was deleted, counting stops at video_deleted_at.
 *
 * Earnings: views x rate / 1,000, capped at the escrowed budget.
 */
final class ClippingEarnings
{
    public static function windowDays(): int
    {
        return (int) config('trendstar.clipping.window_days', 30);
    }

    public static function windowEndsAt(ClippingDeal $deal): ?CarbonImmutable
    {
        if ($deal->posted_at === null) {
            return null;
        }

        return CarbonImmutable::instance($deal->posted_at)->addDays(self::windowDays());
    }

    /**
     * Latest in-window snapshot total, or 0 when nothing was counted.
     *
     * API snapshots are preferred over manual ones: the latest in-window
     * snapshot with source 'api' wins over any manual snapshot, however
     * new the manual one is — the platform's own count is the honest
     * figure. The latest manual snapshot counts only when no API snapshot
     * exists in the window. The deletion cutoff (read_at <= min(window
     * end, video_deleted_at)) applies to both sources.
     */
    public static function countedViews(ClippingDeal $deal, ?CarbonInterface $now = null): int
    {
        if ($deal->posted_at === null) {
            return 0;
        }

        $start = CarbonImmutable::instance($deal->posted_at);
        $end = self::windowEndsAt($deal);

        // Counting stops at deletion, if the video was deleted.
        if ($deal->video_deleted_at !== null && $deal->video_deleted_at->lessThan($end)) {
            $end = CarbonImmutable::instance($deal->video_deleted_at);
        }

        $snapshot = $deal->snapshots()
            ->where('read_at', '>=', $start)
            ->where('read_at', '<=', $end)
            ->where('source', 'api')
            ->orderBy('read_at', 'desc')
            ->orderBy('id', 'desc')
            ->first()
            ?? $deal->snapshots()
                ->where('read_at', '>=', $start)
                ->where('read_at', '<=', $end)
                ->orderBy('read_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

        return $snapshot ? (int) $snapshot->views_total : 0;
    }

    /** Pro-rata earnings in minor units, capped at the escrowed budget. */
    public static function earningsMinor(ClippingDeal $deal, ?CarbonInterface $now = null): int
    {
        $views = self::countedViews($deal, $now);

        if ($views <= 0) {
            return 0;
        }

        $earned = intdiv($views * (int) $deal->rate_per_1000_minor, 1000);

        return min($earned, (int) $deal->budget_minor);
    }
}
