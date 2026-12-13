<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;

/**
 * Reads public totals for a connected account. The sandbox fixture client
 * stands in until real Meta / Google / TikTok apps exist; per-video
 * fetching resolves one client per platform via SocialApiClientResolver
 * (AppServiceProvider's binding stays Meta-gated for the nightly
 * account totals).
 *
 * $account is nullable: YouTube Data API v3 uses an API key and needs
 * no connected account. Meta / TikTok return null without one.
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
    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int;

    /**
     * The second figure for the same video, or null when the platform
     * provides no second figure (YouTube / TikTok expose a single
     * view count) or the call fails. Recorded alongside `views` on the
     * snapshot (plan §5.2); payout math still reads `views` only.
     * Meta only: `total_video_views` (≥3s plays) from video_insights.
     */
    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int;

    /**
     * Does this video still exist on the platform? Used by the daily
     * clipping hold-check (ClippingHoldCheckService) — verification
     * only, never a view count.
     *
     *  - true: the platform confirms the video exists;
     *  - false: the platform confirms it is gone (deleted / removed);
     *  - null: unknown — API error, unconfigured client, no access, or
     *    any other failure. Callers treat null as "no action", never as
     *    gone and never as exists.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool;
}
