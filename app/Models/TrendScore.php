<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stored TrendScore for one brand/creator pair. Score + components are
 * stored as JSON so a score is always explainable after the fact.
 *
 * MERGED (Lane K base + Lane B extras): Lane K's pair score (brand_user_id
 * / creator_user_id, components JSON, provisional) plus Lane B's
 * profile-keyed bps breakdown; each side reads its own columns.
 */
class TrendScore extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'provisional' => 'boolean',
            'calculated_at' => 'datetime',
            'computed_at' => 'datetime',
            'deals_counted' => 'integer',
            'fake_view_flags' => 'integer',
            'on_time_delivery_bps' => 'integer',
            'revision_rate_bps' => 'integer',
            'score' => 'integer',
            'views_per_taka_bps' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }
}
