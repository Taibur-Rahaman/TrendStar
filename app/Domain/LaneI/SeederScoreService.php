<?php

namespace App\Domain\LaneI;

use App\Models\GiftShipment;
use App\Models\SeederScore;
use App\Models\User;
use App\Support\DeadlockRetry;

/**
 * Seeder score: recomputed from a creator's shipments on every transition.
 * Only the shipment's current status counts — a posted shipment was once
 * shipped and received, but it scores as posted (+10), not +10 +3 +1.
 *
 * Points (config/live_challenge_gifting.php): posted +10, received +3,
 * shipped +1, no_post -5, lost -5. Pending scores 0.
 */
final class SeederScoreService
{
    public function recomputeFor(int $creatorUserId): SeederScore
    {
        return DeadlockRetry::transaction(function () use ($creatorUserId) {
            // Lock the creator's user row so concurrent transitions of
            // different shipments (or a first seed racing a transition)
            // serialise the recompute: the last one to run reads every
            // committed status, and the unique score row is created
            // once instead of colliding.
            User::query()->whereKey($creatorUserId)->lockForUpdate()->firstOrFail();

            $points = config('live_challenge_gifting.seeder_score_points', [
                'posted' => 10, 'received' => 3, 'shipped' => 1, 'no_post' => -5, 'lost' => -5,
            ]);

            $score = 0;
            $posts = 0;
            foreach (GiftShipment::where('creator_user_id', $creatorUserId)->pluck('status') as $status) {
                $score += (int) ($points[$status] ?? 0);
                if ($status === 'posted') {
                    $posts++;
                }
            }

            $row = SeederScore::firstOrNew(['creator_user_id' => $creatorUserId]);
            $row->forceFill([
                'score' => $score,
                'posts_count' => $posts,
            ]);
            $row->forceFill(['shortlisted' => $row->meetsShortlistRule()])->save();

            return $row->fresh();
        });
    }

    /** Creators shortlisted for Paid work: score >= 20 with >= 2 posts. */
    public static function shortlisted()
    {
        return SeederScore::query()
            ->where('shortlisted', true)
            ->with('creator')
            ->orderByDesc('score');
    }
}
