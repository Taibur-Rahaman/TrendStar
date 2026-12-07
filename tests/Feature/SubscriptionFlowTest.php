<?php

namespace Tests\Feature;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Models\Deal;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_subscribe_to_brand_pro(): void
    {
        $user = User::factory()->create();

        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);

        $this->assertTrue($subscription->isActive());
        $this->assertSame(SubscriptionPlan::BrandPro, $subscription->plan);
        $this->assertTrue($user->hasActiveSubscription(SubscriptionPlan::BrandPro));
        $this->assertSame(149900, $subscription->payments()->first()->amount_minor);
        $this->assertSame('stub', $subscription->payments()->first()->gateway);
        $this->assertFalse($subscription->payments()->first()->live);
        $this->assertStringStartsWith('stub-', $subscription->payments()->first()->reference);
    }

    public function test_user_can_subscribe_to_creator_boost(): void
    {
        $user = User::factory()->create();

        app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::CreatorBoost);

        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::CreatorBoost));
        $this->assertSame(29900, Subscription::first()->payments()->first()->amount_minor);
    }

    public function test_duplicate_subscription_is_blocked(): void
    {
        $user = User::factory()->create();
        $service = app(SubscriptionService::class);
        $service->subscribe($user, SubscriptionPlan::BrandPro);

        $this->expectException(InvalidArgumentException::class);
        $service->subscribe($user, SubscriptionPlan::BrandPro);

        $this->assertCount(1, Subscription::all());
    }

    public function test_one_account_can_hold_both_plans(): void
    {
        $user = User::factory()->create();
        $service = app(SubscriptionService::class);

        $service->subscribe($user, SubscriptionPlan::BrandPro);
        $service->subscribe($user, SubscriptionPlan::CreatorBoost);

        $this->assertCount(2, $user->fresh()->subscriptions);
        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));
        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::CreatorBoost));
    }

    public function test_sponsor_premium_records_a_99900_payment_with_price_decided(): void
    {
        $user = User::factory()->create();

        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::SponsorPremium, ['niche' => 'food']);

        $payment = $subscription->payments()->first();
        $this->assertSame(99900, $payment->amount_minor);
        $this->assertSame('BDT', $payment->currency);
        $this->assertFalse($payment->live);
        $this->assertArrayNotHasKey('price_undecided', $subscription->meta ?? []);
        $this->assertArrayNotHasKey('price_undecided', $payment->meta ?? []);
        $this->assertSame('food', $subscription->meta['niche']);
    }

    public function test_cancel_keeps_access_until_period_end(): void
    {
        $user = User::factory()->create();
        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);

        app(SubscriptionService::class)->cancel($subscription);

        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));
    }

    public function test_renew_extends_the_period(): void
    {
        $user = User::factory()->create();
        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
        $endsAt = $subscription->ends_at;

        app(SubscriptionService::class)->renew($subscription->fresh());

        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt->copy()->addMonth()));
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
        $this->assertCount(2, $subscription->fresh()->payments);
    }

    public function test_subscription_pages_work_over_http(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/subscriptions')
            ->assertOk()
            ->assertSee('Brand Pro')
            ->assertSee('Creator Boost')
            ->assertSee('Sponsor Premium')
            ->assertSee('BDT 999/mo');

        $this->actingAs($user)->post('/subscriptions', ['plan' => 'brand_pro'])
            ->assertRedirect(route('subscriptions.index'));

        $this->assertDatabaseHas('subscriptions', ['user_id' => $user->id, 'plan' => 'brand_pro']);

        $this->actingAs($user)->post('/subscriptions', ['plan' => 'brand_pro'])
            ->assertSessionHasErrors('plan');

        $this->assertSame(1, Subscription::count());
    }

    public function test_subscribing_creates_no_deal_rows(): void
    {
        $user = User::factory()->create();

        app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
        app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::CreatorBoost);

        $this->assertSame(0, Deal::count());
    }
}
