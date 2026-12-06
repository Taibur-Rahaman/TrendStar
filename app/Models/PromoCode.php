<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One promo code per creator per campaign. The code itself is never
 * shown in order history — OrderHistoryPresenter is the single shaper
 * and only ever renders the final amount.
 *
 * MERGED (Lane J base + Lane B extras): Lane J's user/campaign keying plus
 * Lane B's SoftDeletes and creator-profile link.
 */
class PromoCode extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'commission_bps' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(AffiliateSale::class);
    }

    public function affiliateSales(): HasMany
    {
        return $this->hasMany(AffiliateSale::class);
    }
}
