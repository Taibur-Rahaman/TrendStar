<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;

/**
 * Sandbox-only fixture client. Deterministic totals per account so the
 * nightly snapshot job and its tests behave the same every run.
 * Never bound in production (see AppServiceProvider).
 */
final class SandboxSocialApiClient implements SocialApiClient
{
    public function totalsFor(SocialAccount $account): array
    {
        $seed = ($account->id ?? 1) * 137 + strlen($account->platform->value) * 53;

        return [
            'followers' => 1_000 + $seed,
            'views_prev_30d' => 10_000 + $seed * 10,
            'avg_view' => 500 + $seed,
            'engagement_rate' => 4.25,
        ];
    }

    /**
     * Deterministic fixture views per video ID, mirroring the seed-based
     * determinism in totalsFor(). Null for an empty/unsupported ID —
     * the refresh service records nothing on null.
     */
    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        return 1_000 + (crc32($videoId) % 50_000);
    }

    /**
     * Deterministic fixture second figure (WS-1): a fixed slice below
     * the public figure, mirroring the real relationship (≥3s plays
     * are a subset of all views). Null for an empty/unsupported ID.
     */
    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        $views = $this->fetchVideoViews($account, $videoId);

        if ($views === null) {
            return null;
        }

        return max(0, $views - (crc32($videoId.'|total') % 500));
    }

    /** Sandbox fixture: the video always exists (there is no real platform to ask). */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        return true;
    }
}
