<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CashbackLedger — TrendStar Lane B schema model (table `cashback_ledger`).
 */
class CashbackLedger extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cashback_minor' => 'integer',
            'deal_no_in_month' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function dealCreator(): BelongsTo
    {
        return $this->belongsTo(DealCreator::class, 'deal_creator_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
