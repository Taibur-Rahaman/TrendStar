<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MonthlyDealCounter — TrendStar Lane B schema model (table `monthly_deal_counters`).
 */
class MonthlyDealCounter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cashback_paid_minor' => 'integer',
            'completed_deals' => 'integer',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
