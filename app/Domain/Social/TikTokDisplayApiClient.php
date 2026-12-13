<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok Display API client for per-video views (WS-1).
 *
 * POST https://open.tiktokapis.com/v2/video/query/?fields=id,view_count
 * with {"filters": {"video_ids": [id]}} and the creator's user access
 * token (Bearer) from the connected SocialAccount
 * → data.videos[0].view_count.
 *
 * Honest limitation, recorded here and in the tests: TikTok has NO
 * public URL → views endpoint. The Display API video/query endpoint
 * only returns videos owned by the authorized creator, so this client
 * works for creator-connected accounts ONLY (the OAuth connect flow
 * is WS-2's build) — a video from any other creator errors and maps
 * to null. Nothing here scrapes TikTok pages or calls a third-party
 * vendor: an unfetchable video records no snapshot, never a guess.
 * User access tokens are short-lived (~24h); refresh is WS-2's job —
 * an expired token errors and maps to null here.
 *
 * The Display API exposes only view_count per video, so
 * fetchTotalVideoViews() always returns null (no second figure exists
 * to record for TikTok).
 *
 * `totalsFor()` throws, same pattern as the Meta client: live account
 * totals are not implemented.
 */
final class TikTokDisplayApiClient implements SocialApiClient
{
    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^\d+$/', $videoId)) {
            return null;
        }

        $token = $account?->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->withToken($token)->post(
            'https://open.tiktokapis.com/v2/video/query/?fields=id,view_count',
            ['filters' => ['video_ids' => [$videoId]]],
        );

        if (! $response->successful()) {
            // 401 (expired/invalid token), 403 (video not owned by the
            // authorized creator), 400/500: no snapshot this run.
            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['data']['videos'][0]['view_count'])) {
            return null;
        }

        $viewCount = $data['data']['videos'][0]['view_count'];

        return is_numeric($viewCount) ? (int) $viewCount : null;
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // The Display API video/query endpoint exposes a single figure
        // (view_count) per video; there is no second total to record.
        return null;
    }
}
