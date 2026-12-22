<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Real Meta Graph API client for per-video views (DESIGN.md §8.5).
 *
 * GET https://graph.facebook.com/v27.0/{video-id}?fields=views,post_views
 * with the creator's Page access token from the connected SocialAccount.
 *
 * Only usable for Pages the creator connected to TrendStar (the OAuth
 * Page-connection flow in OAuthConnectService + MetaOAuthService): for
 * any other video the API errors instead of returning a count, and
 * every access error maps to null — "no snapshot this run", never 0.
 *
 * `totalsFor()` throws, same pattern as before: live account totals are
 * not implemented.
 */
final class MetaGraphSocialApiClient implements SocialApiClient
{
    public const API_VERSION = 'v27.0';

    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $token = $account?->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($videoId),
            [
                'fields' => 'views,post_views',
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            // Access errors (100/33 unsupported get request, 200
            // permissions error, 10 permission denied, 190 token
            // expired) and any other failure: no snapshot this run.
            // Error 190 means the Page token itself is dead, so the
            // account is marked disconnected with a reconnect state —
            // the next refresh run must not keep retrying a dead token.
            if ((int) $response->json('error.code') === 190) {
                $account->markTokenInvalid(190);
            }

            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        // `views` is the primary public figure; `post_views` is the
        // fallback when the node reports only that field.
        foreach (['views', 'post_views'] as $field) {
            if (isset($data[$field]) && is_numeric($data[$field])) {
                return (int) $data[$field];
            }
        }

        return null;
    }

    /**
     * Existence check for the hold-check: the same node GET as
     * fetchVideoViews(), but the answer is exists / gone / unknown.
     *
     *  - error 100 or 33 ("unsupported get request": the node is gone
     *    or was never a video the token can see) → false;
     *  - error 190 (dead Page token) → null AND markTokenInvalid(190),
     *    exactly as fetchVideoViews() does — a dead token is unknown,
     *    not a deletion;
     *  - any other error → null (unknown, no action);
     *  - success (any node body) → true.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $token = $account?->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($videoId),
            [
                'fields' => 'views,post_views',
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            $code = (int) $response->json('error.code');

            if ($code === 100 || $code === 33) {
                return false;
            }

            if ($code === 190) {
                $account?->markTokenInvalid(190);
            }

            return null;
        }

        return true;
    }

    /**
     * Second figure (WS-1, plan §5.2): `total_video_views` (plays ≥3s,
     * lifetime) from video_insights.
     *
     * GET /{video-id}/video_insights?metric=total_video_views with the
     * creator's Page token → data[0].values[0].value. Needs `read_insights`
     * plus a person who can perform the ANALYZE task on the Page, so it
     * may return null in practice until App Review grants read_insights
     * — the refresh service then records `views` with a null second
     * figure instead of failing the run. Any error maps to null.
     */
    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $token = $account?->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($videoId).'/video_insights',
            [
                'metric' => 'total_video_views',
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['data'][0]['values'][0]['value'])) {
            return null;
        }

        $value = $data['data'][0]['values'][0]['value'];

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Post → attached video ID (G6): a `facebook.com/<page>/posts/<id>`
     * link names a post, not a video, so the video ID must come from
     * the post node itself.
     *
     * GET /{page-id}_{post-id}?fields=attachments{media_type,target{id}}
     * with the creator's Page token. The first attachment whose
     * media_type is a video and whose target ID is numeric wins —
     * there is deliberately no `object_id` fallback, because that
     * ID names whatever is attached (a photo post's object_id is a
     * photo, not a video). Any
     * doubt — malformed Graph post ID, no token, API error, no video
     * attachment — returns null, never a guess. Error 190 marks the
     * token invalid exactly as fetchVideoViews() does.
     *
     * Honest limitation: this shape is implemented from the
     * documented post/attachment fields and verified only against
     * faked HTTP; it has NOT been confirmed against live Graph (no
     * Meta app / Page token exists yet — PLAN.md G1/G11). Until that
     * confirmation, treat a null here as "unresolved", which is how
     * every caller already treats it.
     */
    public function resolvePostVideoId(?SocialAccount $account, string $graphPostId): ?string
    {
        if (! preg_match('/^\d+_\d+$/', $graphPostId)) {
            return null;
        }

        $token = $account?->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($graphPostId),
            [
                'fields' => 'attachments{media_type,target{id}}',
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            if ((int) $response->json('error.code') === 190) {
                $account->markTokenInvalid(190);
            }

            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        $attachments = $data['attachments']['data'] ?? null;

        if (is_array($attachments)) {
            foreach ($attachments as $attachment) {
                if (! is_array($attachment)) {
                    continue;
                }

                $mediaType = $attachment['media_type'] ?? null;
                $targetId = $attachment['target']['id'] ?? null;

                if (is_string($mediaType)
                    && in_array($mediaType, ['video_inline', 'video'], true)
                    && (is_string($targetId) || is_int($targetId))
                    && preg_match('/^\d+$/', (string) $targetId)) {
                    return (string) $targetId;
                }
            }
        }

        return null;
    }
}
