<?php

namespace App\Domain\SmartMatch;

use App\Models\CreatorProfile;

/**
 * Local rule-based Smart Match scoring — ৳0, no third-party AI API.
 * Pure function of database data, deterministic, total 0–100:
 *   niche      40 primary / 25 adjacent / 0
 *   audience   30 (engagement scaled to 20, +10 if recent-views data exists)
 *   performance 30 (TrendScore → 15, rating → 10, completed deals → 5)
 *
 * "Last 30 days views" is proxied by the creator's effective recent views:
 * avg_views_last_10 (populated nightly from the last 10 connected-social
 * snapshots) when it is > 0, else the legacy avg_views. The scorer reads
 * that one figure via CreatorProfile::effectiveAvgViews(); swap in the real
 * 30-day snapshot when the connected-stats lane lands.
 */
final class SmartMatchScorer
{
    public const NICHE_PRIMARY = 40;

    public const NICHE_ADJACENT = 25;

    public const AUDIENCE_MAX = 30;

    public const PERFORMANCE_MAX = 30;

    public function score(CreatorProfile $creator, string $primaryNiche, array $adjacentNiches = []): int
    {
        return min(100, $this->nicheScore($creator, $primaryNiche, $adjacentNiches)
            + $this->audienceScore($creator)
            + $this->performanceScore($creator));
    }

    public function nicheScore(CreatorProfile $creator, string $primaryNiche, array $adjacentNiches = []): int
    {
        if (self::matchesNiche($creator, $primaryNiche)) {
            return self::NICHE_PRIMARY;
        }

        foreach ($adjacentNiches as $niche) {
            if (self::matchesNiche($creator, $niche)) {
                return self::NICHE_ADJACENT;
            }
        }

        return 0;
    }

    public function audienceScore(CreatorProfile $creator): int
    {
        // Engagement rate is a percent (e.g. 6.8): 10% engagement earns the full 20.
        $engagement = min((int) round((float) $creator->engagement_rate * 2), 20);
        // +10 when recent-views data exists (effectiveAvgViews: last-10
        // snapshots first, legacy avg_views as fallback).
        $views = $creator->effectiveAvgViews() > 0 ? 10 : 0;

        return $engagement + $views;
    }

    public function performanceScore(CreatorProfile $creator): int
    {
        $trend = min((int) round((float) $creator->trend_score / 100 * 15), 15);
        $rating = min((int) round((float) $creator->rating * 2), 10);
        $deals = min((int) round(min((int) $creator->completed_deals, 10) / 2), 5);

        return $trend + $rating + $deals;
    }

    /**
     * A niche key matches a creator by category OR by niche label, so "diy"
     * matches the "DIY" label and "home" matches "Home & Living" as well as
     * the home category.
     */
    public static function matchesNiche(CreatorProfile $creator, string $key): bool
    {
        $key = mb_strtolower(trim($key));

        if ($key === '') {
            return false;
        }

        return mb_strtolower((string) $creator->category) === $key
            || str_contains(mb_strtolower((string) $creator->niche_label), $key);
    }
}
