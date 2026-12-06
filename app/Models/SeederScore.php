<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeederScore extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shortlisted' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    /** The lane shortlist rule: score >= 20 with >= 2 posted seedings. */
    public function meetsShortlistRule(): bool
    {
        return $this->score >= (int) config('live_challenge_gifting.seeder_shortlist_score', 20)
            && $this->posts_count >= (int) config('live_challenge_gifting.seeder_shortlist_min_posts', 2);
    }
}
