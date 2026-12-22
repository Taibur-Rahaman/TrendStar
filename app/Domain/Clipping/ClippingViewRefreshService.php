<?php

namespace App\Domain\Clipping;

use App\Domain\Social\InstagramBusinessDiscoveryClient;
use App\Domain\Social\InstagramSocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\SocialPlatform;
use App\Models\ClippingDeal;
use App\Models\SocialAccount;
use Carbon\CarbonInterface;

/**
 * Nightly per-video view refresh (DESIGN.md §8.7, WS-1).
 *
 * For each posted clipping deal inside its 30-day window, first retries
 * G6 short-link / post-link resolution for deals whose link never
 * resolved at submit time, then resolves the per-platform client,
 * fetches the video's current views (and the second figure where the
 * platform provides one), and
 * records the values via the existing
 * ClippingDealService::recordSnapshot(..., 'api') sink.
 *
 * Skips silently — no snapshot, no error — on: unconfigured platform
 * (resolver returns null), no connected account (except YouTube, whose
 * API-key auth needs none), null fetch result (API error / unsupported /
 * unresolvable), or a deal outside its window. A null is never recorded
 * as 0 and never overwrites manual data. Money math (ClippingEarnings)
 * is untouched: auto-fetched snapshots are just ClippingViewSnapshot
 * rows flowing through the existing counting logic.
 */
final class ClippingViewRefreshService
{
    public function __construct(
        private readonly SocialApiClientResolver $clients,
        private readonly ClippingDealService $deals,
    ) {}

    /**
     * @return array{checked: int, recorded: int, skipped: int}
     */
    public function refreshDue(?CarbonInterface $now = null): array
    {
        $now = $now ?? now();

        // G6: deals whose link never resolved at submit time (short
        // link / post link) are included so resolution is retried
        // here; isCandidate() below keeps non-video links (e.g.
        // example.com) out of the checked count, as before.
        $deals = ClippingDeal::query()
            ->whereNotNull('posted_at')
            ->whereNotNull('post_url')
            ->where('view_window_start', '<=', $now)
            ->where('view_window_end', '>', $now)
            ->whereHas('deal', fn ($q) => $q->where('status', 'posted'))
            ->with('deal')
            ->get();

        $checked = 0;
        $recorded = 0;
        $skipped = 0;

        $postLinks = new ClippingPostLinkResolver($this->clients);

        foreach ($deals as $clipping) {
            if (! $postLinks->isCandidate($clipping)) {
                continue;
            }

            $checked++;

            // G6 backfill: retry short-link / post-link resolution
            // for deals submitted before it existed (or whose
            // redirect failed at submit). Still unresolved = skip,
            // no snapshot, exactly like a null fetch.
            if ($clipping->post_platform === null || $clipping->external_video_id === null) {
                if (! $postLinks->resolveAndPersist($clipping)) {
                    $skipped++;
                    continue;
                }
            }

            $platform = SocialPlatform::tryFrom((string) $clipping->post_platform);

            if ($platform === null) {
                $skipped++;
                continue;
            }

            // Per-platform client (WS-1): null means the platform is not
            // configured (no Meta app / no YouTube key) — skip silently
            // instead of crashing the nightly command.
            $client = $this->clients->forPlatform($platform);

            if ($client === null) {
                $skipped++;
                continue;
            }

            $account = SocialAccount::query()
                ->where('user_id', $clipping->deal->creator_user_id)
                ->where('platform', $platform)
                ->where('status', 'connected')
                ->first();

            // Instagram (PLAN.md §5.3): creator-connected insights
            // (§5.3b) read the creator's own media with their Page
            // token, and Business Discovery (§5.3a) authenticates as
            // TrendStar's own IG account, so the creator need not
            // connect anything for the fallback. Only when there is
            // NO connected account at all is a transient, unpersisted
            // account built from the username form of the stored post
            // URL (carrying only that username, for Business
            // Discovery) — a real connected account is never replaced,
            // or its token / IG account ID would be lost.
            if ($platform === SocialPlatform::Instagram
                && ($client instanceof InstagramSocialApiClient || $client instanceof InstagramBusinessDiscoveryClient)
                && $account === null) {
                $username = (new VideoUrlResolver)->instagramUsername((string) $clipping->post_url);
                $account = $username !== null
                    ? new SocialAccount(['metadata' => ['instagram_username' => $username]])
                    : $account;
            }

            // YouTube is API-key auth and Instagram Business Discovery
            // is TrendStar-account auth: both fetch with no connected
            // creator account (the Instagram composite itself returns
            // not_configured / null, with no HTTP call, when neither
            // IG route is available). Every other platform needs the
            // creator's connected account (and its token).
            if ($account === null && $platform !== SocialPlatform::Youtube
                && ! $client instanceof InstagramSocialApiClient
                && ! $client instanceof InstagramBusinessDiscoveryClient) {
                $skipped++;
                continue;
            }

            $views = $client->fetchVideoViews($account, (string) $clipping->external_video_id);

            if ($views === null) {
                $skipped++;
                continue;
            }

            // Second figure only when the first fetched: no wasted
            // insights call on a failed run. Null here is fine — the
            // snapshot records `views` with a null second figure.
            $totalVideoViews = $client->fetchTotalVideoViews($account, (string) $clipping->external_video_id);

            $this->deals->recordSnapshot($clipping, $views, 'api', $now, $totalVideoViews);
            $recorded++;
        }

        return ['checked' => $checked, 'recorded' => $recorded, 'skipped' => $skipped];
    }
}
