<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use RuntimeException;

/**
 * Instagram per-Reel views, both PLAN.md §5.3 routes behind one
 * SocialApiClient, in preference order:
 *
 *  1. Creator-connected insights (§5.3b,
 *     InstagramCreatorInsightsClient) — when the creator connected
 *     their IG Professional account via WS-2 OAuth, their own media
 *     insights (`/{ig-media-id}/insights?metric=views`) are the
 *     primary source: first-party data for their own Reel, no
 *     dependence on TrendStar's account or on a username in the link.
 *  2. Business Discovery (§5.3a, InstagramBusinessDiscoveryClient) —
 *     the fallback when the creator has not connected (or the
 *     creator-connected read came back not_found / unsupported /
 *     error, e.g. the Reel fell out of the recent-50 media window or
 *     the creator token just died with Graph 190): TrendStar's own
 *     IG Professional account reads the Reel's `view_count` by
 *     username + permalink. Only attempted once TrendStar's account
 *     is configured; dormant before that.
 *  3. The pre-§5.3 MetaGraphSocialApiClient fallback — kept only for
 *     the exact shape it served before: no usable creator connection
 *     AND Business Discovery not configured, but a Meta app exists.
 *     It is never attempted after a creator-connected or Business
 *     Discovery attempt, because an IG shortcode is not a Facebook
 *     video node ID and that call could only error (and a spurious
 *     190 there must not disconnect a creator whose real read was
 *     already tried).
 *
 * Views recorded through any route flow into the same snapshot sink
 * (ClippingDealService::recordSnapshot(..., 'api')); the known
 * definition difference is documented on the two clients (Business
 * Discovery `view_count` includes paid + crossposted Facebook views;
 * creator insights `views` is the media's own figure). There is no
 * second figure on either IG route, so fetchTotalVideoViews() is
 * null.
 *
 * Dormant behaviour: with no connected creator account, no
 * Business Discovery config and no Meta app, every call returns
 * `not_configured` / null and makes no HTTP request — the resolver
 * can hand this client out unconditionally, exactly like the TikTok
 * token-only client.
 *
 * `totalsFor()` throws, same pattern as the other live clients.
 */
final class InstagramSocialApiClient implements SocialApiClient
{
    public function __construct(
        private readonly InstagramCreatorInsightsClient $creatorInsights = new InstagramCreatorInsightsClient,
        private readonly InstagramBusinessDiscoveryClient $businessDiscovery = new InstagramBusinessDiscoveryClient,
        private readonly MetaGraphSocialApiClient $metaFallback = new MetaGraphSocialApiClient,
    ) {}

    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        return $this->fetchReelViews($account, $videoId)['views'];
    }

    /**
     * The preference chain with an explicit status and the route that
     * produced the figure, so callers and tests can tell
     * creator-connected / Business Discovery / dormant / unsupported /
     * not-found / error apart instead of collapsing everything to
     * null. Status values match the two IG clients'.
     *
     * @return array{status: string, views: int|null, source: string|null}
     */
    public function fetchReelViews(?SocialAccount $account, string $shortcode): array
    {
        $creatorAttempted = false;
        $creatorResult = null;

        // 1. Creator-connected insights, when the creator connected.
        if (InstagramCreatorInsightsClient::isUsable($account)) {
            $creatorAttempted = true;
            $creatorResult = $this->creatorInsights->fetchReelViews($account, $shortcode);

            if ($creatorResult['status'] === InstagramCreatorInsightsClient::STATUS_OK) {
                return [...$creatorResult, 'source' => 'creator_insights'];
            }
        }

        // 2. Business Discovery fallback, once TrendStar's own IG
        // account is configured. The username comes from the
        // creator's connected metadata or the transient account the
        // refresh / hold services build from the post URL.
        if (InstagramBusinessDiscoveryClient::isConfigured()) {
            $username = $account?->metadata['instagram_username'] ?? null;
            $discoveryResult = $this->businessDiscovery->fetchReelViews(
                is_string($username) ? $username : null,
                $shortcode,
            );

            if ($discoveryResult['status'] === InstagramBusinessDiscoveryClient::STATUS_OK) {
                return [...$discoveryResult, 'source' => 'business_discovery'];
            }

            // Fallback exhausted. Report the creator-connected result
            // when there was one (it is the primary route and its
            // status — e.g. a 190 disconnect — is the actionable
            // one), unless it merely could not find the Reel while
            // Business Discovery gave a more specific answer.
            if ($creatorAttempted
                && $creatorResult['status'] !== InstagramCreatorInsightsClient::STATUS_NOT_FOUND) {
                return [...$creatorResult, 'source' => null];
            }

            return [...$discoveryResult, 'source' => null];
        }

        if ($creatorAttempted) {
            return [...$creatorResult, 'source' => null];
        }

        // 3. Pre-§5.3 fallback, only in the shape it always served:
        // a Meta app exists but neither IG route is available. With
        // no Meta app either, Instagram is dormant / not_configured.
        if (! (config('services.meta.client_id') && config('services.meta.client_secret'))) {
            return [
                'status' => InstagramCreatorInsightsClient::STATUS_NOT_CONFIGURED,
                'views' => null,
                'source' => null,
            ];
        }

        $views = $this->metaFallback->fetchVideoViews($account, $shortcode);

        return $views !== null
            ? ['status' => InstagramCreatorInsightsClient::STATUS_OK, 'views' => $views, 'source' => 'meta_graph']
            : ['status' => InstagramCreatorInsightsClient::STATUS_ERROR, 'views' => null, 'source' => null];
    }

    /**
     * Existence check for the hold-check, same preference order:
     * creator-connected media match, then Business Discovery
     * permalink match — either confirms existence (true). Neither IG
     * route can prove a deletion (recent-50 window), so every other
     * IG outcome is unknown (null). The Meta fallback keeps its old
     * semantics (including a confirmed-gone false) only when it is
     * the sole available route, as before §5.3.
     */
    public function videoExists(?SocialAccount $account, string $videoId): ?bool
    {
        if (InstagramCreatorInsightsClient::isUsable($account)) {
            if ($this->creatorInsights->videoExists($account, $videoId) === true) {
                return true;
            }

            // Creator route could not confirm: Business Discovery may
            // still confirm presence; it can never prove deletion.
            return InstagramBusinessDiscoveryClient::isConfigured()
                ? $this->businessDiscovery->videoExists($account, $videoId)
                : null;
        }

        if (InstagramBusinessDiscoveryClient::isConfigured()) {
            return $this->businessDiscovery->videoExists($account, $videoId);
        }

        if (! (config('services.meta.client_id') && config('services.meta.client_secret'))) {
            return null;
        }

        return $this->metaFallback->videoExists($account, $videoId);
    }

    public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
    {
        // Neither IG route exposes a second figure (see class
        // docblock); the Meta fallback's video_insights total is a
        // Facebook-video figure and is not read for an IG shortcode.
        return null;
    }
}
