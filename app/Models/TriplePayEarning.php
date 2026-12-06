<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ledger row for one leg of Triple Pay: flat fee, per-view pay, or
 * promo-code commission. Money is always in minor units.
 */
class TriplePayEarning extends Model
{
    protected $guarded = ['id'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function affiliateSale(): BelongsTo
    {
        return $this->belongsTo(AffiliateSale::class);
    }
}
