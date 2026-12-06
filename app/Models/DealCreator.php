<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * DealCreator — TrendStar Lane B schema model (table `deal_creators`).
 */
class DealCreator extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cashback_minor' => 'integer',
            'platform_cut_minor' => 'integer',
            'share_amount_minor' => 'integer',
            'split_bps' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function cashbackLedgers(): HasMany
    {
        return $this->hasMany(CashbackLedger::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
