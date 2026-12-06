<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CreatorDeliverySetting — TrendStar Lane B schema model (table `creator_delivery_settings`).
 */
class CreatorDeliverySetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'default_exclusivity_days' => 'integer',
            'default_revisions' => 'integer',
            'rush_turnaround_days' => 'integer',
            'standard_turnaround_days' => 'integer',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
