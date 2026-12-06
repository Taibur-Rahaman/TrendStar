<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ChallengeEntry — one creator's video entry in a challenge pool.
 *
 * MERGED (Lane I base + Lane B extras): Lane I's user-based entry plus Lane
 * B's profile link and payout casts; `views_counted` (B) and `counted_views`
 * (I) coexist, each side reads its own.
 */
class ChallengeEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'participation_amount_minor' => 'integer',
            'prize_amount_minor' => 'integer',
            'rank_position' => 'integer',
            'views_counted' => 'integer',
        ];
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(ChallengePool::class, 'challenge_pool_id');
    }

    public function challengePool(): BelongsTo
    {
        return $this->belongsTo(ChallengePool::class, 'challenge_pool_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function viewReports(): HasMany
    {
        return $this->hasMany(ChallengeViewReport::class);
    }

    /** Last instant at which a view report still counts for this entry. */
    public function viewWindowEndsAt(): CarbonInterface
    {
        $days = (int) config('live_challenge_gifting.challenge_view_window_days', 30);

        return $this->submitted_at->copy()->addDays($days);
    }

    public function viewWindowOpenAt(CarbonInterface $at): bool
    {
        return $at->greaterThanOrEqualTo($this->submitted_at)
            && $at->lessThanOrEqualTo($this->viewWindowEndsAt());
    }
}
