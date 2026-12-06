<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored Smart Match score: unique per sponsor + creator, upserted idempotently by the nightly job.
 *
 * MERGED (Lane H base + Lane B extras): Lane H's 0–100 score/group/badge per
 * sponsor live alongside Lane B's bps breakdown (niche/audience/performance
 * + total_score) and campaign/brand_profile links; each side reads its own
 * columns.
 */
class SmartMatchScore extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'audience_match_bps' => 'integer',
            'computed_at' => 'datetime',
            'niche_match_bps' => 'integer',
            'performance_bps' => 'integer',
            'total_score' => 'integer',
        ];
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sponsor_user_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
