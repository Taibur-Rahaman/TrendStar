<?php

namespace App\Domain\Clipping;

use App\Domain\Social\SocialApiClient;
use App\Enums\SocialPlatform;
use App\Models\ClippingDeal;
use App\Models\SocialAccount;
use Carbon\CarbonInterface;

/**
 * Nightly per-video view refresh (DESIGN.md §8.7).
 *
 * For each posted clipping deal inside its 30-day window with a resolved
 * video ID, looks up the creator's connected SocialAccount for that
 * platform, fetches the video's current views, and records the value via
 * the existing ClippingDealService::recordSnapshot(..., 'api') sink.
 *
 * Skips silently — no snapshot, no error — on: no connected account,
 * null fetch result (API error / unsupported / unresolvable), or a deal
 * outside its window. A null is never recorded as 0 and never overwrites
 * manual data. Money math (ClippingEarnings) is untouched: auto-fetched
 * snapshots are just ClippingViewSnapshot rows flowing through the
 * existing counting logic.
 */
final class ClippingViewRefreshService
{
    public function __construct(
        private readonly SocialApiClient $client,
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

            $account = SocialAccount::query()
                ->where('user_id', $clipping->deal->creator_user_id)
                ->where('platform', $platform)
                ->where('status', 'connected')
                ->first();

            if ($account === null) {
                $skipped++;
                continue;
            }

            $views = $this->client->fetchVideoViews($account, (string) $clipping->external_video_id);

            if ($views === null) {
                $skipped++;
                continue;
            }

            $this->deals->recordSnapshot($clipping, $views, 'api', $now);
            $recorded++;
        }

        return ['checked' => $checked, 'recorded' => $recorded, 'skipped' => $skipped];
    }
}
