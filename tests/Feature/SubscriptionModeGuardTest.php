<?php

namespace Tests\Feature;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Enums\Mode;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * WS-5B / G21: CreatorBoost is a creator-only plan. The subscriptions
 * index view only hides it in Brand mode, so the server-side guards in
 * SubscriptionService::subscribe() and ::renew() are what stop direct
 * POSTs in Brand mode. BrandPro and SponsorPremium have no mode
 * restriction.
 */
class SubscriptionModeGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_boost_subscription_in_brand_mode_throws_at_the_service(): void
    {
        $brandMode = User::factory()->create(['active_mode' => Mode::Brand]);

        try {
            app(SubscriptionService::class)->subscribe($brandMode, SubscriptionPlan::CreatorBoost);
            $this->fail('Expected InvalidArgumentException for CreatorBoost in Brand mode.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Creator Boost is only available in Creator mode.', $e->getMessage());
        }

        $this->assertSame(0, Subscription::count());
    }

    public function test_creator_boost_post_in_brand_mode_is_rejected_and_creates_nothing(): void
    {
        $brandMode = User::factory()->create(['active_mode' => Mode::Brand]);

        $this->actingAs($brandMode)->post('/subscriptions', ['plan' => 'creator_boost'])
            ->assertSessionHasErrors('plan');

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $brandMode->id, 'plan' => 'creator_boost']);
        $this->assertSame(0, Subscription::count());
    }

    public function test_creator_boost_post_in_creator_mode_succeeds(): void
    {
        $creatorMode = User::factory()->create(['active_mode' => Mode::Creator]);

        $this->actingAs($creatorMode)->post('/subscriptions', ['plan' => 'creator_boost'])
            ->assertRedirect(route('subscriptions.index'));

        $this->assertDatabaseHas('subscriptions', ['user_id' => $creatorMode->id, 'plan' => 'creator_boost', 'status' => 'active']);
    }

    public function test_brand_mode_can_still_subscribe_to_brand_pro_and_sponsor_premium(): void
    {
        $brandMode = User::factory()->create(['active_mode' => Mode::Brand]);

        $this->actingAs($brandMode)->post('/subscriptions', ['plan' => 'brand_pro'])
            ->assertRedirect(route('subscriptions.index'));
        $this->actingAs($brandMode)->post('/subscriptions', ['plan' => 'sponsor_premium', 'niche' => 'food'])
            ->assertRedirect(route('subscriptions.index'));

        $this->assertDatabaseHas('subscriptions', ['user_id' => $brandMode->id, 'plan' => 'brand_pro']);
        $this->assertDatabaseHas('subscriptions', ['user_id' => $brandMode->id, 'plan' => 'sponsor_premium']);
        $this->assertSame(2, Subscription::count());
    }

    public function test_creator_boost_renewal_in_brand_mode_throws_at_the_service(): void
    {
        $brandMode = User::factory()->create(['active_mode' => Mode::Brand]);
        $subscription = $this->existingSubscription($brandMode, SubscriptionPlan::CreatorBoost);
        $endsAt = $subscription->ends_at->copy();

        try {
            app(SubscriptionService::class)->renew($subscription);
            $this->fail('Expected InvalidArgumentException for CreatorBoost renewal in Brand mode.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Creator Boost is only available in Creator mode.', $e->getMessage());
        }

        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt));
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(0, $subscription->payments()->count());
    }

    public function test_creator_boost_renewal_post_in_brand_mode_is_rejected_and_changes_nothing(): void
    {
        $brandMode = User::factory()->create(['active_mode' => Mode::Brand]);
        $subscription = $this->existingSubscription($brandMode, SubscriptionPlan::CreatorBoost);
        $endsAt = $subscription->ends_at->copy();

        $this->actingAs($brandMode)
            ->from(route('subscriptions.index'))
            ->post(route('subscriptions.renew', $subscription))
            ->assertRedirect(route('subscriptions.index'))
            ->assertSessionHasErrors(['plan' => 'Creator Boost is only available in Creator mode.']);

        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt));
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(0, $subscription->payments()->count());
    }

    public function test_creator_boost_renewal_in_creator_mode_succeeds(): void
    {
        $creatorMode = User::factory()->create(['active_mode' => Mode::Creator]);
        $subscription = $this->existingSubscription($creatorMode, SubscriptionPlan::CreatorBoost);
        $endsAt = $subscription->ends_at->copy();

        app(SubscriptionService::class)->renew($subscription);

        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt->addMonth()));
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(1, $subscription->payments()->count());
    }

    public function test_brand_pro_and_sponsor_premium_renew_in_either_mode(): void
    {
        foreach ([Mode::Brand, Mode::Creator] as $mode) {
            foreach ([SubscriptionPlan::BrandPro, SubscriptionPlan::SponsorPremium] as $plan) {
                $user = User::factory()->create(['active_mode' => $mode]);
                $subscription = $this->existingSubscription($user, $plan);
                $endsAt = $subscription->ends_at->copy();

                app(SubscriptionService::class)->renew($subscription);

                $this->assertTrue(
                    $subscription->fresh()->ends_at->equalTo($endsAt->addMonth()),
                    "{$plan->label()} should renew in {$mode->value} mode."
                );
                $this->assertFalse($subscription->fresh()->cancel_at_period_end);
                $this->assertSame(1, $subscription->payments()->count());
            }
        }
    }

    private function existingSubscription(User $user, SubscriptionPlan $plan): Subscription
    {
        return Subscription::create([
            'user_id' => $user->id,
            'plan' => $plan,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addDay(),
            'cancel_at_period_end' => true,
            'meta' => $plan === SubscriptionPlan::SponsorPremium ? ['niche' => 'food'] : [],
        ]);
    }
}
