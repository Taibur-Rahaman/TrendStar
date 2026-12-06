<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * RateCard — TrendStar Lane B schema model (table `rate_cards`).
 */
class RateCard extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'base_amount_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function rateCardItems(): HasMany
    {
        return $this->hasMany(RateCardItem::class);
    }
}
