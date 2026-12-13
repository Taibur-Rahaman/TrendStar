<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * YouTube Data API v3 client for per-video views (WS-1).
 *
 * GET https://www.googleapis.com/youtube/v3/videos?part=statistics&id={id}&key={apiKey}
 * → items[0].statistics.viewCount.
 *
 * API-key auth only (YOUTUBE_API_KEY, config services.youtube.api_key):
 * public videos need NO creator OAuth and NO connected SocialAccount —
 * the key identifies the TrendStar project, not the creator, so the
 * $account argument is ignored and may be null. Private / unlisted /
 * deleted videos return no items, which maps to null ("no snapshot
 * this run", never 0). Quota cost: 1 unit per call.
 *
 * YouTube provides no separate total_video_views figure: statistics
 * only exposes viewCount, so fetchTotalVideoViews() always returns
 * null (documented, not faked).
 *
 * `totalsFor()` throws, same pattern as the Meta client: live account
 * totals are not implemented.
 */
final class YoutubeApiClient implements SocialApiClient
{
    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $apiKey = config('services.youtube.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://www.googleapis.com/youtube/v3/videos',
            [
                'part' => 'statistics',
                'id' => $videoId,
                'key' => $apiKey,
            ],
        );

        if (! $response->successful()) {
            // Quota / key / not-found errors: no snapshot this run.
            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['items'][0]['statistics']['viewCount'])) {
            // No items: private / unlisted / deleted / nonexistent video.
            return null;
        }

        $viewCount = $data['items'][0]['statistics']['viewCount'];

        return is_numeric($viewCount) ? (int) $viewCount : null;
    }

    /**
     * Existence check for the hold-check: a successful response with no
     * items means the video is private / unlisted / deleted /
     * nonexistent — confirmed gone (false). A non-successful response
     * (quota / key error) is unknown (null). Items present → true.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $apiKey = config('services.youtube.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://www.googleapis.com/youtube/v3/videos',
            [
                'part' => 'statistics',
                'id' => $videoId,
                'key' => $apiKey,
            ],
        );

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['items']) || ! is_array($data['items'])) {
            return null;
        }

        return count($data['items']) > 0;
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // YouTube statistics expose a single official figure (viewCount);
        // there is no separate ≥3s-plays total to record.
        return null;
    }
}
