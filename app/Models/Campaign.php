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

class Campaign extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return [
            'deliverables' => 'array',
            'video_types' => 'array',
            'addons' => 'array',
            'deadline' => 'date',
            'is_clipping' => 'boolean',
            'is_bulk_hire' => 'boolean',
            'platforms' => 'array',
            'deliverable_summary' => 'array',
            'budget_minor' => 'integer',
            'is_featured' => 'boolean',
            'auto_approve_hours' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function createdByTeamMember(): BelongsTo
    {
        return $this->belongsTo(BrandTeamMember::class, 'created_by_team_member_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CampaignItem::class);
    }

    public function challengePool(): HasOne
    {
        return $this->hasOne(ChallengePool::class);
    }

    public function giftingTrackings(): HasMany
    {
        return $this->hasMany(GiftingTracking::class);
    }

    public function smartMatchScores(): HasMany
    {
        return $this->hasMany(SmartMatchScore::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function crmIssues(): HasMany
    {
        return $this->hasMany(CrmIssue::class);
    }

    public function clippingDeals(): HasMany
    {
        return $this->hasMany(ClippingDeal::class);
    }

    public function isClipping(): bool
    {
        return (bool) $this->is_clipping;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(CampaignApplication::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    /** Brand Pro: the campaign owner's account has an active brand_pro subscription. */
    public function isFeatured(): bool
    {
        return $this->owner?->hasActiveSubscription(SubscriptionPlan::BrandPro) ?? false;
    }

    /**
     * Featured campaigns first, via an EXISTS subquery on subscriptions — no
     * denormalised flag to drift. Chained before the recency sort.
     */
    public function scopeFeaturedFirst(Builder $query): Builder
    {
        return $query->orderByRaw(
            'EXISTS (SELECT 1 FROM subscriptions WHERE subscriptions.user_id = campaigns.user_id AND subscriptions.plan = ? AND subscriptions.status = ? AND subscriptions.ends_at > ?) DESC',
            [SubscriptionPlan::BrandPro->value, 'active', now()],
        );
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }
}
