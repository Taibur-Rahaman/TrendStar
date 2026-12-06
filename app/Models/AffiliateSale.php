<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One buyer purchase made through a creator's promo code.
 *
 * MERGED (Lane J base + Lane B extras): Lane J's user/campaign keying plus
 * Lane B's casts and deal/live-session/brand-profile links; `sale_minor`
 * (J) and `sale_amount_minor` (B) coexist, each side reads its own.
 */
class AffiliateSale extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'commission_minor' => 'integer',
            'occurred_at' => 'datetime',
            'sale_amount_minor' => 'integer',
        ];
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function liveSession(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }
}
