<?php

namespace App\Domain\Subscriptions;

/**
 * What a subscription payment is worth, and to whom.
 *
 * Locked plan rule: a subscription fee is NOT a deal. No 30% commission,
 * no referral share — TrendStar keeps 100% of the fee. This class never
 * touches CommissionCalculator on purpose.
 */
final class SubscriptionBilling
{
    public function __construct(
        public readonly SubscriptionPlan $plan,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly int $commissionMinor = 0,
        public readonly int $referralMinor = 0,
    ) {}

    public static function forPlan(SubscriptionPlan $plan): self
    {
        return new self(
            plan: $plan,
            amountMinor: $plan->priceMinor(),
            currency: $plan->currency(),
        );
    }

    /** Everything left after commission and referral — always the full fee. */
    public function platformKeepsMinor(): int
    {
        return $this->amountMinor - $this->commissionMinor - $this->referralMinor;
    }
}
