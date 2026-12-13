<?php

namespace App\Models;

use App\Domain\Subscriptions\SubscriptionPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A monthly plan subscription. Status is "active", "cancelled" (admin
 * cancel/refund, ends immediately), or "expired" (period ended, flipped by
 * trendstar:expire-subscriptions); "past_due" is reserved for dunning and
 * no code sets it yet. User cancelling sets cancel_at_period_end and keeps
 * the plan active until ends_at.
 *
 * MERGED (Lane H base + Lane B extras): Lane H drives subscriptions from the
 * config-backed plan enum (plan/starts_at/ends_at/meta); Lane B's plan-table
 * columns (subscription_plan_id/current_period_end/started_at) are kept as
 * nullable extras. NOTE: `SubscriptionPlan` here is the DOMAIN enum; the
 * plan-table model is referenced by fully-qualified name below.
 */
class Subscription extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'plan' => SubscriptionPlan::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'meta' => 'array',
            'current_period_end' => 'date',
            'started_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->ends_at !== null && $this->ends_at->isFuture();
    }
}
