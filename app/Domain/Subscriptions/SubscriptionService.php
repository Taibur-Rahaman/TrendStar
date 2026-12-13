<?php

namespace App\Domain\Subscriptions;

use App\Enums\Mode;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Monthly subscriptions: subscribe, cancel at period end, renew, expire.
 * Every subscribe/renew records a SubscriptionPayment through the gateway
 * (the stub today: live=false, "stub-…" ref, charged at the plan price).
 * Subscription money never creates a Deal and never touches commissions.
 */
final class SubscriptionService
{
    public function __construct(
        private readonly BillingGateway $gateway = new NullBillingGateway,
    ) {}

    /**
     * @param  array<string, mixed>  $meta  e.g. ['niche' => 'food'] for Sponsor Premium.
     */
    public function subscribe(User $user, SubscriptionPlan $plan, array $meta = []): Subscription
    {
        $this->assertPlanAvailableInMode($user, $plan);

        if ($user->hasActiveSubscription($plan)) {
            throw new InvalidArgumentException("You already have an active {$plan->label()} subscription.");
        }

        $billing = SubscriptionBilling::forPlan($plan);

        if ($plan->isPriceUndecided()) {
            $meta['price_undecided'] = true;
        }

        return DB::transaction(function () use ($user, $plan, $billing, $meta) {
            $receipt = $this->gateway->charge($billing->amountMinor, $billing->currency, $meta);

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan' => $plan,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
                'cancel_at_period_end' => false,
                'meta' => array_filter($meta, fn ($v) => $v !== null),
            ]);

            SubscriptionPayment::create([
                'subscription_id' => $subscription->id,
                'user_id' => $user->id,
                'amount_minor' => $billing->amountMinor,
                'currency' => $billing->currency,
                'gateway' => $this->gateway->name(),
                'reference' => $receipt->reference,
                'live' => $receipt->live,
                'meta' => array_filter($meta, fn ($v) => $v !== null),
            ]);

            return $subscription;
        });
    }

    /** Cancel at period end: the subscription stays active until ends_at. */
    public function cancel(Subscription $subscription): Subscription
    {
        $subscription->forceFill(['cancel_at_period_end' => true])->save();

        return $subscription;
    }

    /** Extend by one month from the current end (or from now if already past) and clear the cancel flag. */
    public function renew(Subscription $subscription): Subscription
    {
        $plan = $subscription->plan;
        $this->assertPlanAvailableInMode($subscription->user, $plan);
        $billing = SubscriptionBilling::forPlan($plan);

        return DB::transaction(function () use ($subscription, $billing) {
            $receipt = $this->gateway->charge($billing->amountMinor, $billing->currency, $subscription->meta ?? []);

            $endsAt = $subscription->ends_at && $subscription->ends_at->isFuture()
                ? $subscription->ends_at->copy()->addMonth()
                : now()->addMonth();

            $subscription->forceFill([
                'status' => 'active',
                'ends_at' => $endsAt,
                'cancel_at_period_end' => false,
            ])->save();

            SubscriptionPayment::create([
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'amount_minor' => $billing->amountMinor,
                'currency' => $billing->currency,
                'gateway' => $this->gateway->name(),
                'reference' => $receipt->reference,
                'live' => $receipt->live,
                'meta' => $subscription->meta ?? [],
            ]);

            return $subscription;
        });
    }

    /**
     * G21 (WS-5): CreatorBoost is a creator-only plan. The index view only
     * hides it in Brand mode, so enforce it here for both subscribing and
     * renewing — a direct POST in Brand mode must not be able to do either.
     * BrandPro and SponsorPremium have no mode restriction. A null
     * active_mode reads as Creator, matching the rest of the app.
     */
    private function assertPlanAvailableInMode(User $user, SubscriptionPlan $plan): void
    {
        if ($plan === SubscriptionPlan::CreatorBoost && ($user->active_mode ?? Mode::Creator) !== Mode::Creator) {
            throw new InvalidArgumentException('Creator Boost is only available in Creator mode.');
        }
    }

    /** Mark ended subscriptions expired. Returns how many were expired. */
    public function expireEnded(): int
    {
        return Subscription::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', now())
            ->update(['status' => 'expired']);
    }
}
