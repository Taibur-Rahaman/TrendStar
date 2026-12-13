<?php

namespace App\Domain\Clipping;

use App\Domain\Social\SocialApiClientResolver;
use App\Enums\SocialPlatform;
use App\Models\ClippingDeal;
use App\Models\SocialAccount;
use Carbon\CarbonInterface;

/**
 * Nightly per-video view refresh (DESIGN.md §8.7, WS-1).
 *
 * For each posted clipping deal inside its 30-day window with a resolved
 * video ID, resolves the per-platform client, fetches the video's current
 * views (and the second figure where the platform provides one), and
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

        $deals = ClippingDeal::query()
            ->whereNotNull('posted_at')
            ->whereNotNull('post_platform')
            ->whereNotNull('external_video_id')
            ->where('view_window_start', '<=', $now)
            ->where('view_window_end', '>', $now)
            ->whereHas('deal', fn ($q) => $q->where('status', 'posted'))
            ->with('deal')
            ->get();

        $checked = 0;
        $recorded = 0;
        $skipped = 0;

        foreach ($deals as $clipping) {
            $checked++;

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

            // YouTube is API-key auth: a public video fetches with no
            // connected account. Every other platform needs the
            // creator's connected account (and its token).
            if ($account === null && $platform !== SocialPlatform::Youtube) {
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
