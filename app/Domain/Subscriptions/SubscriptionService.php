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
 *
 * Failure handling (WS-3 G1 groundwork): when the gateway receipt says the
 * charge failed, the attempt is recorded as a subscription_payments row
 * with status='failed' (subscription_id null on a failed subscribe, since
 * no subscription exists yet) and SubscriptionPaymentFailedException is
 * thrown. A failed receipt never creates, extends, or activates a
 * subscription. The stub always succeeds, so its behaviour is unchanged.
 */
final class SubscriptionService
{
    public function __construct(
        private readonly BillingGateway $gateway = new NullBillingGateway,
    ) {}

    /**
     * @param  array<string, mixed>  $meta  e.g. ['niche' => 'food'] for Sponsor Premium.
     *
     * @throws SubscriptionPaymentFailedException when the gateway charge fails
     */
    public function subscribe(User $user, SubscriptionPlan $plan, array $meta = []): Subscription
    {
        $this->assertSelfServeEnabled();
        // Lock the user row for the whole check -> charge -> create
        // sequence (admin grant locks the same row), so simultaneous
        // subscribes/grants cannot both pass the active check and
        // charge/create twice. A failed charge still records its
        // payment row: it is committed, then the exception is thrown.
        // Single-attempt on purpose (no DeadlockRetry): the gateway
        // charge runs inside, so a retry could charge twice.
        $result = DB::transaction(function () use ($user, $plan, $meta) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->refresh();

            $this->assertPlanAvailableInMode($user, $plan);

            if ($user->hasActiveSubscription($plan)) {
                throw new InvalidArgumentException("You already have an active {$plan->label()} subscription.");
            }

            $billing = SubscriptionBilling::forPlan($plan);

            if ($plan->isPriceUndecided()) {
                $meta['price_undecided'] = true;
            }

            $meta = array_filter($meta, fn ($v) => $v !== null);

            $receipt = $this->gateway->charge($billing->amountMinor, $billing->currency, $meta);

            if (! $receipt->succeeded) {
                $this->recordPayment(null, $user->id, $billing, $receipt, array_merge($meta, [
                    'plan' => $plan->value,
                    'failure_reason' => $receipt->failureReason,
                ]));

                return new SubscriptionPaymentFailedException($receipt->failureReason);
            }

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan' => $plan,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
                'cancel_at_period_end' => false,
                'meta' => $meta,
            ]);

            $this->recordPayment($subscription, $user->id, $billing, $receipt, $meta);

            return $subscription;
        });

        if ($result instanceof SubscriptionPaymentFailedException) {
            throw $result;
        }

        return $result;
    }

    /** Cancel at period end: the subscription stays active until ends_at. */
    public function cancel(Subscription $subscription): Subscription
    {
        $subscription->forceFill(['cancel_at_period_end' => true])->save();

        return $subscription;
    }

    /**
     * Extend by one month from the current end (or from now if already past) and clear the cancel flag.
     *
     * @throws SubscriptionPaymentFailedException when the gateway charge fails;
     *                                            the subscription is left untouched
     */
    public function renew(Subscription $subscription): Subscription
    {
        $this->assertSelfServeEnabled();
        // Lock user -> subscription and re-read ends_at inside, so two
        // simultaneous renewals serialise: each charge extends the
        // then-current end by a month (the sequential outcome) instead
        // of both extending the same stale end. Failed-charge handling
        // matches subscribe(): record commits, exception after.
        // Single-attempt on purpose (no DeadlockRetry): the gateway
        // charge runs inside, so a retry could charge twice.
        $result = DB::transaction(function () use ($subscription) {
            User::query()->whereKey($subscription->user_id)->lockForUpdate()->firstOrFail();
            Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $subscription->refresh();
            $subscription->loadMissing('user');

            $plan = $subscription->plan;
            $this->assertPlanAvailableInMode($subscription->user, $plan);
            $billing = SubscriptionBilling::forPlan($plan);
            $meta = $subscription->meta ?? [];

            $receipt = $this->gateway->charge($billing->amountMinor, $billing->currency, $meta);

            if (! $receipt->succeeded) {
                $this->recordPayment($subscription, $subscription->user_id, $billing, $receipt, array_merge($meta, [
                    'plan' => $plan->value,
                    'failure_reason' => $receipt->failureReason,
                ]));

                return new SubscriptionPaymentFailedException($receipt->failureReason);
            }

            $endsAt = $subscription->ends_at && $subscription->ends_at->isFuture()
                ? $subscription->ends_at->copy()->addMonth()
                : now()->addMonth();

            $subscription->forceFill([
                'status' => 'active',
                'ends_at' => $endsAt,
                'cancel_at_period_end' => false,
            ])->save();

            $this->recordPayment($subscription, $subscription->user_id, $billing, $receipt, $meta);

            return $subscription;
        });

        if ($result instanceof SubscriptionPaymentFailedException) {
            throw $result;
        }

        return $result;
    }

    /** @param  array<string, mixed>  $meta */
    private function recordPayment(?Subscription $subscription, int $userId, SubscriptionBilling $billing, BillingReceipt $receipt, array $meta): void
    {
        SubscriptionPayment::create([
            'subscription_id' => $subscription?->id,
            'user_id' => $userId,
            'amount_minor' => $billing->amountMinor,
            'currency' => $billing->currency,
            'gateway' => $this->gateway->name(),
            'reference' => $receipt->reference,
            'live' => $receipt->live,
            'status' => $receipt->succeeded ? 'succeeded' : 'failed',
            'meta' => array_filter($meta, fn ($v) => $v !== null),
        ]);
    }

    /**
     * G21 (WS-5): CreatorBoost is a creator-only plan. The index view only
     * hides it in Brand mode, so enforce it here for both subscribing and
     * renewing — a direct POST in Brand mode must not be able to do either.
     * BrandPro and SponsorPremium have no mode restriction. A null
     * active_mode reads as Creator, matching the rest of the app.
     */
    /**
     * Stub-billing gate (2026-12-26): while the gateway is the stub
     * (no real charge), self-serve subscribe/renew must not activate
     * or extend a paid subscription for free. Default OFF in config;
     * admin manual grant (SubscriptionAdminController::grant) does not
     * pass through here and stays available, and existing active
     * subscriptions are untouched. A live gateway also satisfies the
     * gate even if the flag was left off.
     */
    private function assertSelfServeEnabled(): void
    {
        if ((bool) config('trendstar.subscriptions.self_serve_enabled', false) || $this->gateway->isLive()) {
            return;
        }

        throw new InvalidArgumentException(
            'Online subscription payment is not open yet, so this subscription cannot be started or renewed here. '
            .'No payment was taken. Please contact TrendStar support to arrange it manually.'
        );
    }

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
