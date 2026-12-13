<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;

/**
 * Reads public totals for a connected account. The sandbox fixture client
 * stands in until real Meta / Google / TikTok apps exist; swap the
 * binding in AppServiceProvider when a real client is ready.
 */
interface SocialApiClient
{
    /**
     * @return array{followers: int, views_prev_30d: int, avg_view: int, engagement_rate: float}
     */
    public function totalsFor(SocialAccount $account): array;

    /**
     * Cumulative views for one video, or null when this run has no
     * snapshot to record (unresolvable ID, unsupported platform,
     * API error, no access). Callers treat null as "no snapshot this
     * run" — never as 0.
     */
    public function fetchVideoViews(SocialAccount $account, string $videoId): ?int;
}
