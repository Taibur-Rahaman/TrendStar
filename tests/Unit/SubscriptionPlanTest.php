<?php

namespace Tests\Unit;

use App\Domain\Subscriptions\SubscriptionBilling;
use App\Domain\Subscriptions\SubscriptionPlan;
use Tests\TestCase;

class SubscriptionPlanTest extends TestCase
{
    public function test_brand_pro_price_is_locked_at_149900_minor(): void
    {
        $this->assertSame(149900, SubscriptionPlan::BrandPro->priceMinor());
        $this->assertSame('Brand Pro', SubscriptionPlan::BrandPro->label());
    }

    public function test_creator_boost_price_is_locked_at_29900_minor(): void
    {
        $this->assertSame(29900, SubscriptionPlan::CreatorBoost->priceMinor());
        $this->assertSame('Creator Boost', SubscriptionPlan::CreatorBoost->label());
    }

    public function test_sponsor_premium_price_is_locked_at_99900_minor(): void
    {
        $this->assertSame(99900, SubscriptionPlan::SponsorPremium->priceMinor());
        $this->assertFalse(SubscriptionPlan::SponsorPremium->isPriceUndecided());
        $this->assertFalse(SubscriptionPlan::BrandPro->isPriceUndecided());
        $this->assertFalse(SubscriptionPlan::CreatorBoost->isPriceUndecided());
    }

    public function test_subscription_billing_has_no_commission(): void
    {
        $billing = SubscriptionBilling::forPlan(SubscriptionPlan::BrandPro);

        $this->assertSame(149900, $billing->amountMinor);
        $this->assertSame(0, $billing->commissionMinor);
    }

    public function test_subscription_billing_has_no_referral_and_platform_keeps_everything(): void
    {
        $billing = SubscriptionBilling::forPlan(SubscriptionPlan::CreatorBoost);

        $this->assertSame(0, $billing->referralMinor);
        $this->assertSame(29900, $billing->platformKeepsMinor());
        $this->assertSame($billing->amountMinor, $billing->platformKeepsMinor());
    }

    public function test_all_three_plans_are_defined_with_labels_and_perks(): void
    {
        $this->assertCount(3, SubscriptionPlan::cases());

        foreach (SubscriptionPlan::cases() as $plan) {
            $this->assertNotSame('', $plan->label());
            $this->assertNotEmpty($plan->perks());
            $this->assertSame($plan->priceMinor(), $plan->config()['price_minor']);
        }
    }
}
