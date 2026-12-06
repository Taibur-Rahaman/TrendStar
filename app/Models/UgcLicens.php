<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * UgcLicens — TrendStar Lane B schema model (table `ugc_licenses`).
 */
class UgcLicens extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'file_delivered_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function ugcListing(): BelongsTo
    {
        return $this->belongsTo(UgcListing::class, 'ugc_listing_id');
    }
}
