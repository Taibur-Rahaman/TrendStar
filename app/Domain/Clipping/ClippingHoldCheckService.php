<?php

namespace App\Domain\Clipping;

use App\Domain\Social\SocialApiClientResolver;
use App\Enums\SocialPlatform;
use App\Models\ClippingDeal;
use App\Models\SocialAccount;
use Carbon\CarbonInterface;

/**
 * Daily clipping hold-check (WS-5A, G8): verifies, during the 7-day
 * payout hold, that each finalized clipping video still exists and its
 * live view count has not dropped below what was counted at finalize().
 *
 * THE HOLDBACK RULE (documented here because it is enforced by the
 * combination of this check + the existing release blocks, not by a
 * single gate): earnings are only released after the 7-day hold AND
 * after this daily check has verified the video still exists with views
 * >= counted. The hold is 7 days and this check runs daily, so the
 * check runs several times during every hold — no extra enforcement is
 * needed. When the check finds a problem it only writes the two flags
 * the release lane already honours:
 *
 *  - video confirmed gone → video_deleted_at = now() on the
 *    ClippingDeal. PayoutRelease::isBlocked() already blocks release
 *    for video_deleted_at >= approved_at (isDeletedDuringHold()), and
 *    finalize() + dueForFinalize() already exclude flagged deals. The
 *    admin reviews the deal in the existing flags queue
 *    (Admin\ClippingAdminController::flags, ?show=flagged). No new
 *    queue is built.
 *  - fresh views < views_counted → fake_view_flagged = true, which the
 *    same existing blocks already honour (finalize, release, flags
 *    queue).
 *
 * Verification-only: this service NEVER records snapshots. A null /
 * unknown answer (API error, dead token, unconfigured platform, no
 * connected account) means no action at all.
 *
 * Honest limitation: when the platform is unconfigured (the resolver
 * returns null) the check skips the deal (unknown) and release proceeds
 * as today — the hold-check cannot prove anything without a configured
 * platform client. The same applies when the creator has no connected
 * account (except YouTube, whose API-key auth needs none).
 */
final class ClippingHoldCheckService
{
    public function __construct(
        private readonly SocialApiClientResolver $clients,
    ) {}

    /**
     * @return array{checked: int, deleted: int, flagged: int, skipped: int}
     */
    public function checkDue(?CarbonInterface $now = null): array
    {
        $now = $now ?? now();

        $deals = ClippingDeal::query()
            ->whereNotNull('post_platform')
            ->whereNotNull('external_video_id')
            ->whereHas('deal', fn ($q) => $q->where('status', 'in_hold'))
            ->with('deal')
            ->get();

        $checked = 0;
        $deleted = 0;
        $flagged = 0;
        $skipped = 0;

        foreach ($deals as $clipping) {
            $checked++;

            // Already decided by an earlier run / the admin: nothing to
            // re-prove, and re-stamping video_deleted_at would drift the
            // recorded deletion date.
            if ($clipping->video_deleted_at !== null || $clipping->fake_view_flagged) {
                $skipped++;
                continue;
            }

            $platform = SocialPlatform::tryFrom((string) $clipping->post_platform);

            if ($platform === null) {
                $skipped++;
                continue;
            }

            // Unconfigured platform: unknown, no action.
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

            // YouTube is API-key auth: a public video checks with no
            // connected account. Every other platform needs the
            // creator's connected account (and its token).
            if ($account === null && $platform !== SocialPlatform::Youtube) {
                $skipped++;
                continue;
            }

            $exists = $client->videoExists($account, (string) $clipping->external_video_id);

            if ($exists === false) {
                $clipping->forceFill(['video_deleted_at' => $now])->save();
                $deleted++;
                continue;
            }

            if ($exists === null) {
                $skipped++;
                continue;
            }

            $views = $client->fetchVideoViews($account, (string) $clipping->external_video_id);

            if ($views !== null && $views < (int) $clipping->views_counted) {
                $clipping->forceFill(['fake_view_flagged' => true])->save();
                $flagged++;
            }
        }

        return ['checked' => $checked, 'deleted' => $deleted, 'flagged' => $flagged, 'skipped' => $skipped];
    }
}
