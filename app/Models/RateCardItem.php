<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * RateCardItem — TrendStar Lane B schema model (table `rate_card_items`).
 */
class RateCardItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'is_offered' => 'boolean',
            'multiplier_bps' => 'integer',
        ];
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class, 'rate_card_id');
    }
}
