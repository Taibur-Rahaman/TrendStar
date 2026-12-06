<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GiftingTracking — TrendStar Lane B schema model (table `gifting_trackings`).
 */
class GiftingTracking extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'product_value_minor' => 'integer',
            'received_at' => 'datetime',
            'shipped_at' => 'datetime',
            'shortlisted_for_paid' => 'boolean',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
