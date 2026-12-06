<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ChallengePool — a challenge campaign prize pool.
 *
 * MERGED (Lane I base + Lane B extras): Lane I's brand-based pool plus Lane
 * B's campaign link and casts; `max_participants` (B) and
 * `participant_limit` (I) coexist, each side reads its own.
 */
class ChallengePool extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'prize_split' => 'array',
            'entry_deadline' => 'datetime',
            'escrowed_at' => 'datetime',
            'judged_at' => 'datetime',
            'max_participants' => 'integer',
            'pool_amount_minor' => 'integer',
            'result_announced_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ChallengeEntry::class);
    }

    public function challengeEntries(): HasMany
    {
        return $this->hasMany(ChallengeEntry::class);
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(ChallengePrize::class);
    }

    /** Top-3 prize split in percent: 1st / 2nd / 3rd. */
    public function prizeSplit(): array
    {
        return $this->prize_split
            ?? config('live_challenge_gifting.challenge_default_prize_split', [50, 30, 20]);
    }

    public function isJudged(): bool
    {
        return $this->status === 'judged';
    }
}
