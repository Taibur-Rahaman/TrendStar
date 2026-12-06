<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A brand + creator pair, trusted after 2 successful deals together.
 *
 * MERGED (Lane J base + Lane B extras): Lane J's user-keyed trust plus
 * Lane B's profile links, spend tracking and last-deal link.
 */
class TrustedPair extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'successful_deals' => 'integer',
            'trusted_at' => 'datetime',
            'is_trusted' => 'boolean',
            'total_spent_minor' => 'integer',
            'trusted_since' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function lastDeal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'last_deal_id');
    }

    public function isTrusted(): bool
    {
        return $this->trusted_at !== null;
    }
}
