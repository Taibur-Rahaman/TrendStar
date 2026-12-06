<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CreatorPrivateDetail — TrendStar Lane B schema model (table `creator_private_details`).
 */
class CreatorPrivateDetail extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payout_phone_verified_at' => 'datetime',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
