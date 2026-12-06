<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * LiveSession — live selling / page takeover session.
 *
 * MERGED (Lane I base + Lane B extras): Lane I's brand/creator/title/flat-fee
 * flow plus Lane B's casts and session_type/duration/product_list/page_url
 * columns. affiliateSales() is Lane I's (LiveAffiliateSale) — the
 * controller loads it; Lane B's AffiliateSale table is a separate
 * promo-code sale table whose own model keeps its liveSession() back-relation.
 */
class LiveSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'product_list' => 'array',
            'report_comments' => 'integer',
            'report_sales_minor' => 'integer',
            'report_views' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(LiveSessionProduct::class)->orderBy('sort_order');
    }

    public function affiliateSales(): HasMany
    {
        return $this->hasMany(LiveAffiliateSale::class);
    }

    /** Affiliate rate for this session, or the lane default when none was set. */
    public function affiliateRate(): int
    {
        return $this->affiliate_rate_percent
            ?? (int) config('live_challenge_gifting.live_affiliate_default_rate_percent', 10);
    }

    public function isScheduled(): bool
    {
        return $this->status === 'scheduled';
    }

    public function isLive(): bool
    {
        return $this->status === 'live';
    }
}
