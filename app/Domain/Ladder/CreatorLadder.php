<?php

namespace App\Domain\Ladder;

use App\Models\CreatorLadderHistory;
use App\Models\CreatorProfile;

/**
 * Creator Ladder: Seed -> Rising -> Star -> Ambassador.
 *
 * Levels come from completed deals, TrendScore, on-time delivery and
 * rating — NEVER from follower counts. A level change writes a history
 * row so the ladder is auditable.
 *
 * Perks are early campaign access + top search ONLY. Faster payout is
 * NOT a perk at any level — the 7-day hold applies to every payout,
 * at every ladder level.
 */
final class CreatorLadder
{
    public const LEVELS = ['seed', 'rising', 'star', 'ambassador'];

    /** Perks for ladder levels. Faster payout is deliberately absent. */
    public static function perks(): array
    {
        return config('trendstar.ladder.perks');
    }

    public static function evaluate(CreatorProfile $profile): string
    {
        $thresholds = config('trendstar.ladder.thresholds');

        foreach (['ambassador', 'star', 'rising'] as $level) {
            $t = $thresholds[$level];

            if ((int) $profile->completed_deals >= $t['completed_deals']
                && (int) $profile->trend_score >= $t['trend_score']
                && (int) $profile->on_time_delivery_bps >= $t['on_time_delivery_bps']
                && (float) $profile->rating >= $t['rating']
            ) {
                return $level;
            }
        }

        return 'seed';
    }

    /**
     * Re-evaluate the profile's level. On a change, update the profile
     * and write a history row. Returns the history row, or null when
     * the level did not change.
     */
    public function refresh(CreatorProfile $profile): ?CreatorLadderHistory
    {
        $from = $profile->ladder_level ?? 'seed';
        $to = self::evaluate($profile);

        if ($to === $from) {
            return null;
        }

        $profile->forceFill(['ladder_level' => $to])->save();

        return CreatorLadderHistory::create([
            'creator_profile_id' => $profile->id,
            'from_level' => $from,
            'to_level' => $to,
            'reason' => "completed_deals:{$profile->completed_deals},trend_score:{$profile->trend_score},on_time_delivery_bps:{$profile->on_time_delivery_bps},rating:{$profile->rating}",
        ]);
    }
}
