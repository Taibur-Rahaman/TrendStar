<?php

namespace App\Domain\Social;

use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Creator-connected Instagram insights client (PLAN.md §5.3b).
 *
 * For a creator who connected their Instagram Professional account
 * through the WS-2 OAuth Page flow, reads their own Reel/media views
 * with their own Page access token:
 *
 *   1. GET https://graph.facebook.com/v27.0/{ig-user-id}/media
 *          ?fields=id,permalink,media_type,media_product_type&limit=50
 *      — resolve the submitted permalink/shortcode to the IG media ID
 *      by matching it against the connected account's recent media;
 *   2. GET https://graph.facebook.com/v27.0/{ig-media-id}/insights
 *          ?metric=views
 *      — `video_views` is dead since Jan 2025; `views` is the metric.
 *
 * Where the pieces live (WS-2, OAuthConnectService::storePageAccount):
 * `provider_account_id` is the IG Professional account ID, the
 * encrypted `access_token` is the linked Page's access token, and
 * `metadata.instagram_username` is the IG username. No project-level
 * config is needed (the creator's token is the credential, exactly
 * like the TikTok Display client), so this client is always available
 * and simply no-ops to `not_configured` when the creator has not
 * connected — no HTTP request is made in that state.
 *
 * Professional (Business / Creator) accounts only: WS-2 already
 * refuses to connect a personal account (it has no
 * `instagram_business_account` link to a Page), and if Graph still
 * answers error 100 for the media/insights read (personal account,
 * or a media type with no `views` insight) that maps to a clean
 * `unsupported`, never an exception that breaks refresh.
 *
 * Graph error 190 means the creator's Page token itself is dead: the
 * account is marked disconnected with the WS-2 reconnect state
 * (SocialAccount::markTokenInvalid), exactly as the Facebook client
 * does, so the next run does not keep retrying a dead token. (The
 * Business Discovery client must NOT do this — its token is
 * TrendStar's, not the creator's.)
 *
 * Media-edge limit: only the connected account's most recent 50 media
 * are searched for the permalink, so an older Reel maps to
 * `not_found` ("no snapshot this run"), never 0 and never "deleted" —
 * videoExists() therefore returns true only on a permalink match and
 * null otherwise. There is no second figure: `views` is the single
 * insights metric read here, so fetchTotalVideoViews() returns null
 * (documented, not faked).
 *
 * `totalsFor()` throws, same pattern as the other live clients: live
 * account totals are not implemented.
 */
final class InstagramCreatorInsightsClient implements SocialApiClient
{
    public const API_VERSION = 'v27.0';

    public const STATUS_OK = 'ok';

    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ERROR = 'error';

    /**
     * True when this account can be read through creator-connected
     * insights: a connected Instagram account carrying both the IG
     * Professional account ID and its Page access token. The
     * composite InstagramSocialApiClient uses this to decide whether
     * to try this path before falling back to Business Discovery.
     */
    public static function isUsable(?SocialAccount $account): bool
    {
        if ($account === null || $account->platform !== SocialPlatform::Instagram) {
            return false;
        }

        if ($account->status !== 'connected') {
            return false;
        }

        $igUserId = $account->provider_account_id;
        $token = $account->access_token;

        return is_string($igUserId) && preg_match('/^[A-Za-z0-9_-]+$/', $igUserId) === 1
            && is_string($token) && $token !== '';
    }

    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    /**
     * Cumulative views for one Reel, or null when this run has no
     * snapshot to record. $videoId is the Reel shortcode parsed from
     * the post URL; the media ID is resolved from the connected
     * account's own media list.
     */
    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        return $this->fetchReelViews($account, $videoId)['views'];
    }

    /**
     * Creator-connected insights lookup with an explicit status, so
     * callers and tests can tell dormant / unsupported / not-found /
     * error apart instead of collapsing everything to null. Status
     * values match InstagramBusinessDiscoveryClient's.
     *
     * @return array{status: string, views: int|null}
     */
    public function fetchReelViews(?SocialAccount $account, string $shortcode): array
    {
        if ($account !== null && $account->platform !== null
            && $account->platform !== SocialPlatform::Instagram) {
            return ['status' => self::STATUS_UNSUPPORTED, 'views' => null];
        }

        if (! self::isUsable($account)) {
            // No connected account, disconnected/expired connection, or
            // no IG Professional ID / token stored: dormant, and no
            // HTTP request is made.
            return ['status' => self::STATUS_NOT_CONFIGURED, 'views' => null];
        }

        if ($shortcode === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $shortcode)) {
            return ['status' => self::STATUS_UNSUPPORTED, 'views' => null];
        }

        $token = (string) $account->access_token;

        // Step 1: resolve the shortcode to an IG media ID via the
        // connected account's own recent media.
        $resolved = $this->resolveMediaId($account, $shortcode);

        if ($resolved['status'] !== self::STATUS_OK) {
            return ['status' => $resolved['status'], 'views' => null];
        }

        $mediaId = $resolved['media_id'];

        // Step 2: the media's own insights — metric=views.
        $insightsResponse = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($mediaId).'/insights',
            [
                'metric' => 'views',
                'access_token' => $token,
            ],
        );

        if (! $insightsResponse->successful()) {
            return ['status' => $this->errorStatus($account, (int) $insightsResponse->json('error.code')), 'views' => null];
        }

        $views = $this->viewsFromInsights($insightsResponse->json('data'));

        return $views !== null
            ? ['status' => self::STATUS_OK, 'views' => $views]
            // Media found but Graph returned no `views` figure (a
            // media type without that insight): unsupported, never 0.
            : ['status' => self::STATUS_UNSUPPORTED, 'views' => null];
    }

    /**
     * Existence check for the hold-check: a permalink match in the
     * connected account's media confirms the Reel exists (true).
     * Anything else — not in the recent-media window, unsupported,
     * API error, not connected — is unknown (null), never "deleted":
     * the recent-50 window cannot prove a deletion, only presence.
     * Only the media-list match is needed here — no insights call —
     * so an insights failure can never mask a Reel that plainly
     * exists in the creator's own media.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        if (! self::isUsable($account)
            || $videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        return $this->resolveMediaId($account, $videoId)['status'] === self::STATUS_OK
            ? true
            : null;
    }

    /**
     * Resolve a permalink shortcode to the IG media ID in the
     * connected account's recent media (step 1 of fetchReelViews).
     * Assumes isUsable($account) and a well-formed shortcode.
     *
     * @return array{status: string, media_id: string|null}
     */
    private function resolveMediaId(SocialAccount $account, string $shortcode): array
    {
        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode((string) $account->provider_account_id).'/media',
            [
                'fields' => 'id,permalink,media_type,media_product_type',
                'limit' => 50,
                'access_token' => (string) $account->access_token,
            ],
        );

        if (! $response->successful()) {
            return [
                'status' => $this->errorStatus($account, (int) $response->json('error.code')),
                'media_id' => null,
            ];
        }

        $media = $response->json('data');

        if (is_array($media)) {
            foreach ($media as $item) {
                if (! is_array($item) || ! isset($item['id'], $item['permalink'])
                    || ! is_string($item['permalink'])) {
                    continue;
                }

                if ($this->permalinkShortcode($item['permalink']) === $shortcode) {
                    return ['status' => self::STATUS_OK, 'media_id' => (string) $item['id']];
                }
            }
        }

        // Connected and readable, but the Reel is not in the
        // recent-media window (or is not this creator's media).
        return ['status' => self::STATUS_NOT_FOUND, 'media_id' => null];
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // `views` is the single figure read from IG media insights;
        // there is no separate >=3s-plays total to record.
        return null;
    }

    /**
     * Map a Graph error code to a status, applying the WS-2 token
     * rule: 190 (the creator's Page token is dead) marks the account
     * disconnected/reconnect; 100 (invalid parameter / unsupported
     * get request — personal account, or a media type with no views
     * insight) is clean unsupported; everything else is an API error.
     */
    private function errorStatus(SocialAccount $account, int $code): string
    {
        if ($code === 190) {
            if ($account->exists) {
                $account->markTokenInvalid(190);
            }

            return self::STATUS_ERROR;
        }

        return $code === 100 ? self::STATUS_UNSUPPORTED : self::STATUS_ERROR;
    }

    /**
     * The `views` value from an insights payload. Graph returns
     * data[] entries keyed by metric name with values[0].value; some
     * metric shapes use total_value.value instead — accept either,
     * but only for the `views` metric itself.
     */
    private function viewsFromInsights(mixed $data): ?int
    {
        if (! is_array($data)) {
            return null;
        }

        foreach ($data as $entry) {
            if (! is_array($entry) || ($entry['name'] ?? null) !== 'views') {
                continue;
            }

            $value = $entry['values'][0]['value'] ?? $entry['total_value']['value'] ?? null;

            return is_numeric($value) ? (int) $value : null;
        }

        return null;
    }

    /** Shortcode segment of an instagram.com/reel|p/{code}/ permalink. */
    private function permalinkShortcode(string $permalink): ?string
    {
        $path = parse_url($permalink, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $path), fn (string $s): bool => $s !== ''));

        // Permalinks come as /reel/{code}/ or /p/{code}/, sometimes with
        // the username first: /{username}/reel/{code}/.
        foreach ($segments as $i => $segment) {
            if (in_array($segment, ['reel', 'reels', 'p'], true) && isset($segments[$i + 1])) {
                return $segments[$i + 1];
            }
        }

        return null;
    }
}
