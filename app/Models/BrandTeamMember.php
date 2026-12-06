<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BrandTeamMember — TrendStar Lane B schema model (table `brand_team_members`).
 */
class BrandTeamMember extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_decision_maker' => 'boolean',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
