<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Instagram Business Discovery client for per-Reel views (PLAN.md §5.3a).
 *
 * From TrendStar's OWN connected Instagram Professional account, reads
 * another Professional account's Reel `view_count` by username +
 * permalink match:
 *
 *   GET https://graph.facebook.com/v27.0/{trendstar-ig-user-id}
 *       ?fields=business_discovery.username({username})
 *           {username,media.limit(50){id,permalink,view_count,media_type,media_product_type}}
 *       &access_token={trendstar-token}
 *
 * This is the only official route that verifies a public Reel without
 * that creator connecting anything. Professional (Business / Creator)
 * accounts only: a personal account cannot be read this way and maps to
 * a clean `unsupported` result, never an exception that breaks refresh.
 *
 * Known definition (PLAN.md §5.3, recorded, not hidden): Business
 * Discovery `view_count` includes paid views + crossposted Facebook
 * views since Apr 2026 — that is TrendStar's "views" definition for
 * this path unless Sir says otherwise. There is no second figure, so
 * fetchTotalVideoViews() always returns null (documented, not faked).
 *
 * Configuration (dormant until Sir connects TrendStar's own IG
 * Professional account — Meta app + App Review are Sir-gated):
 *  - META_IG_BUSINESS_ACCOUNT_ID: TrendStar's IG Professional user ID
 *    (config services.meta.instagram_business_account_id);
 *  - META_IG_ACCESS_TOKEN: the access token for that account, obtained
 *    through the WS-2 OAuth Page-connection flow for TrendStar's own
 *    Page (config services.meta.instagram_access_token). Config only —
 *    never hard-coded, never logged.
 * When either is absent the client is dormant: every call returns the
 * `not_configured` status / null and makes NO HTTP request, exactly
 * like the Facebook client without a token. The resolver only hands
 * this client out once both are set.
 *
 * The target username comes from the creator's connected SocialAccount
 * metadata (`instagram_username`, stored by OAuthConnectService) when
 * one exists, or from a transient SocialAccount the refresh / hold
 * services build from the username form of the stored post URL
 * (instagram.com/{username}/reel/{shortcode}/). The creator's own
 * token is never used here — Business Discovery authenticates as
 * TrendStar, so a dead TrendStar token (Graph 190) must NOT mark the
 * creator's account disconnected.
 *
 * Media-edge limit: only the account's most recent 50 media are
 * searched for the permalink. A Reel older than that window maps to
 * `not_found` ("no snapshot this run"), never 0 and never "deleted" —
 * videoExists() therefore returns true only on a permalink match and
 * null otherwise.
 *
 * `totalsFor()` throws, same pattern as the Meta / YouTube clients:
 * live account totals are not implemented.
 */
final class InstagramBusinessDiscoveryClient implements SocialApiClient
{
    public const API_VERSION = 'v27.0';

    public const STATUS_OK = 'ok';

    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ERROR = 'error';

    /** True once TrendStar's own IG account ID + token are configured. */
    public static function isConfigured(): bool
    {
        $id = config('services.meta.instagram_business_account_id');
        $token = config('services.meta.instagram_access_token');

        return is_string($id) && $id !== '' && is_string($token) && $token !== '';
    }

    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    /**
     * Cumulative views for one Reel, or null when this run has no
     * snapshot to record. $videoId is the Reel shortcode parsed from
     * the post URL; the username is read from $account metadata.
     */
    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        $username = $account?->metadata['instagram_username'] ?? null;

        return $this->fetchReelViews(is_string($username) ? $username : null, $videoId)['views'];
    }

    /**
     * Business Discovery lookup with an explicit status, so callers and
     * tests can tell dormant / unsupported / not-found / error apart
     * instead of collapsing everything to null.
     *
     * @return array{status: string, views: int|null}
     */
    public function fetchReelViews(?string $username, string $shortcode): array
    {
        if (! self::isConfigured()) {
            return ['status' => self::STATUS_NOT_CONFIGURED, 'views' => null];
        }

        $username = $username !== null ? ltrim(trim($username), '@') : '';

        if ($username === '' || ! preg_match('/^[A-Za-z0-9._]{1,30}$/', $username)
            || $shortcode === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $shortcode)) {
            // No usable username (bare /reel/{code}/ link and no connected
            // account) or a malformed shortcode: nothing to look up.
            return ['status' => self::STATUS_UNSUPPORTED, 'views' => null];
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode((string) config('services.meta.instagram_business_account_id')),
            [
                'fields' => 'business_discovery.username('.$username.'){username,media.limit(50){id,permalink,view_count,media_type,media_product_type}}',
                'access_token' => (string) config('services.meta.instagram_access_token'),
            ],
        );

        if (! $response->successful()) {
            $code = (int) $response->json('error.code');

            // Graph 100 ("invalid parameter" / unsupported get request)
            // is what Business Discovery returns for a personal account
            // or a username that is not a Professional account: clean
            // unsupported, not an error. Everything else (190 dead
            // TrendStar token, 200/10 permissions, rate limits) is an
            // API error — no snapshot this run, and the creator's
            // account is never touched.
            return [
                'status' => $code === 100 ? self::STATUS_UNSUPPORTED : self::STATUS_ERROR,
                'views' => null,
            ];
        }

        $media = $response->json('business_discovery.media.data');

        if (! is_array($media)) {
            // Successful response without a discovery payload: the
            // account is not readable as a Professional account.
            return ['status' => self::STATUS_UNSUPPORTED, 'views' => null];
        }

        foreach ($media as $item) {
            if (! is_array($item) || ! isset($item['permalink']) || ! is_string($item['permalink'])) {
                continue;
            }

            if ($this->permalinkShortcode($item['permalink']) !== $shortcode) {
                continue;
            }

            $viewCount = $item['view_count'] ?? null;

            return is_numeric($viewCount)
                ? ['status' => self::STATUS_OK, 'views' => (int) $viewCount]
                : ['status' => self::STATUS_NOT_FOUND, 'views' => null];
        }

        // Account readable, Reel not in the recent-media window.
        return ['status' => self::STATUS_NOT_FOUND, 'views' => null];
    }

    /**
     * Existence check for the hold-check: a permalink match confirms
     * the Reel exists (true). Anything else — not in the recent-media
     * window, personal account, API error, unconfigured — is unknown
     * (null), never "deleted": Business Discovery cannot prove a
     * deletion, only presence.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        $username = $account?->metadata['instagram_username'] ?? null;
        $result = $this->fetchReelViews(is_string($username) ? $username : null, $videoId);

        return $result['status'] === self::STATUS_OK ? true : null;
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // Business Discovery exposes a single figure (view_count, which
        // already includes paid + crossposted Facebook views — see the
        // class docblock); there is no separate ≥3s-plays total.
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
