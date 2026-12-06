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
}
