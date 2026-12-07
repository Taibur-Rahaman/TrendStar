<?php

namespace App\Models;

use App\Domain\Subscriptions\SubscriptionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CreatorProfile extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return [
            'platforms' => 'array',
            'is_available' => 'boolean',
            'booked_until' => 'date',
            'engagement_rate' => 'decimal:2',
            'rating' => 'decimal:1',
            'on_time_delivery_bps' => 'integer',
            'trend_score' => 'integer',
            'niches' => 'array',
            'languages' => 'array',
            'audience_locations' => 'array',
            'avg_views_last_10' => 'integer',
            'engagement_rate_bps' => 'integer',
            'is_virtual' => 'boolean',
            'completed_deals_count' => 'integer',
            'avg_rating_bps' => 'integer',
            'available_for_work' => 'boolean',
            'is_featured' => 'boolean',
            'deleted_at' => 'datetime',
            'social_handles' => 'array',
            'followers_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function virtualOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'virtual_owner_user_id');
    }

    public function privateDetails(): HasOne
    {
        return $this->hasOne(CreatorPrivateDetail::class);
    }

    public function rateCards(): HasMany
    {
        return $this->hasMany(RateCard::class);
    }

    public function customServices(): HasMany
    {
        return $this->hasMany(CustomService::class);
    }

    public function creatorPackages(): HasMany
    {
        return $this->hasMany(CreatorPackage::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(CreatorAvailability::class);
    }

    public function deliverySettings(): HasOne
    {
        return $this->hasOne(CreatorDeliverySetting::class);
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }

    public function promoCodes(): HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    public function ugcListings(): HasMany
    {
        return $this->hasMany(UgcListing::class);
    }

    public function trendScores(): HasMany
    {
        return $this->hasMany(TrendScore::class);
    }

    public function smartMatchScores(): HasMany
    {
        return $this->hasMany(SmartMatchScore::class);
    }

    public function ladderHistory(): HasMany
    {
        return $this->hasMany(CreatorLadderHistory::class);
    }

    public function monthlyDealCounters(): HasMany
    {
        return $this->hasMany(MonthlyDealCounter::class);
    }

    public function cashbackLedger(): HasMany
    {
        return $this->hasMany(CashbackLedger::class);
    }

    public function connectedSocialAccounts(): HasMany
    {
        return $this->hasMany(ConnectedSocialAccount::class);
    }

    public function bioVerifications(): HasMany
    {
        return $this->hasMany(BioVerification::class);
    }

    public function scopeInCategory(Builder $query, ?string $category): Builder
    {
        return $category ? $query->where('category', $category) : $query;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn ($q) => $q->where('display_name', 'like', $like)
            ->orWhere('niche_label', 'like', $like)
            ->orWhere('city', 'like', $like));
    }

    /**
     * Lane J: ladder-first search ordering — Ambassador first, then Star,
     * Rising, Seed; inside a level, highest TrendScore, then rating.
     * The CASE is a fixed literal, never user input.
     */
    public function scopeLadderFirst(Builder $query): Builder
    {
        return $query->orderByRaw("CASE ladder_level WHEN 'ambassador' THEN 0 WHEN 'star' THEN 1 WHEN 'rising' THEN 2 ELSE 3 END")
            ->orderByDesc('trend_score')
            ->orderByDesc('rating');
    }

    public function isVerified(): bool
    {
        return in_array($this->verification, ['bio_code', 'connected'], true);
    }

    /** Creator Boost: an active creator_boost subscription on the owner's account. */
    public function isBoosted(): bool
    {
        return $this->user?->hasActiveSubscription(SubscriptionPlan::CreatorBoost) ?? false;
    }

    /** A boosted profile is shown as a Featured profile. */
    public function isFeaturedProfile(): bool
    {
        return $this->isBoosted();
    }

    /**
     * Boosted creators first, via an EXISTS subquery on subscriptions — no
     * denormalised flag to drift. Chained before the chosen sort.
     */
    public function scopeBoostedFirst(Builder $query): Builder
    {
        return $query->orderByRaw(
            'EXISTS (SELECT 1 FROM subscriptions WHERE subscriptions.user_id = creator_profiles.user_id AND subscriptions.plan = ? AND subscriptions.status = ? AND subscriptions.ends_at > ?) DESC',
            [SubscriptionPlan::CreatorBoost->value, 'active', now()],
        );
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->display_name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }

    /**
     * Effective recent-views figure. avg_views_last_10 (populated nightly
     * from the last 10 connected-social snapshots — see
     * NightlySnapshotService::syncProfileAvgViewsLast10) is primary when
     * it is > 0; otherwise fall back to the legacy avg_views, so a creator
     * whose snapshots have not landed yet is never shown as 0 views.
     * Readers must use this, never either column directly.
     */
    public function effectiveAvgViews(): int
    {
        return (int) $this->avg_views_last_10 > 0
            ? (int) $this->avg_views_last_10
            : (int) $this->avg_views;
    }
}
