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

    /**
     * Existence check for the hold-check. TikTok's v2 error envelope
     * carries a string `error.code`:
     *
     *  - a not-found code (`video_not_exist`, or the numeric 40007
     *    "object does not exist" the Business API uses for the same
     *    case) → false, confirmed gone;
     *  - any other error (401 expired token, 403 not owned, 429, 5xx)
     *    → null, unknown;
     *  - success with the requested video present → true;
     *  - success with the requested video absent → false: video/query
     *    only returns videos belonging to the authorized user, so a
     *    success that omits the creator's own video means it is gone
     *    from that user's library (deleted or made private). The
     *    consequence is only "release blocked, admin reviews" — the
     *    flag queue — never a money move, so the safe direction on an
     *    omission is to block and let an admin look.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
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
            $code = $response->json('error.code');

            if ($code === 'video_not_exist' || $code === 40007 || $code === '40007') {
                return false;
            }

            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['data']['videos']) || ! is_array($data['data']['videos'])) {
            return null;
        }

        foreach ($data['data']['videos'] as $video) {
            if (is_array($video) && (string) ($video['id'] ?? '') === $videoId) {
                return true;
            }
        }

        return false;
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // The Display API video/query endpoint exposes a single figure
        // (view_count) per video; there is no second total to record.
        return null;
    }
}
