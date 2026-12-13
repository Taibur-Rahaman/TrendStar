<?php

namespace Tests\Feature;

use App\Domain\Subscriptions\BillingGateway;
use App\Domain\Subscriptions\BillingReceipt;
use App\Domain\Subscriptions\NullBillingGateway;
use App\Domain\Subscriptions\SponsorMatchService;
use App\Domain\Subscriptions\SubscriptionPaymentFailedException;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Database\Seeders\TrendstarSettingsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WS-3 subscription-billing hardening (provider-independent slice):
 * G4 dedicated expiry command, G1 receipt failure signal, G6 perk
 * ordering pins, G7b seeder plan code. The stub gateway still succeeds
 * by default — no real money moves anywhere in these tests.
 */
class SubscriptionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function failingGateway(string $reason = 'card_declined'): BillingGateway
    {
        return new class($reason) implements BillingGateway
        {
            public function __construct(private readonly string $reason) {}

            public function charge(int $amountMinor, string $currency, array $meta = []): BillingReceipt
            {
                return new BillingReceipt(
                    reference: 'fake-failed-1',
                    live: false,
                    amountMinor: $amountMinor,
                    currency: $currency,
                    meta: $meta,
                    succeeded: false,
                    failureReason: $this->reason,
                );
            }

            public function isLive(): bool
            {
                return false;
            }

            public function name(): string
            {
                return 'fake';
            }
        };
    }

    private function creator(array $overrides = []): CreatorProfile
    {
        $user = User::factory()->create();
        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 100000,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ], $overrides));
        $profile->user()->associate($user)->save();

        return $profile;
    }

    // ------------------------------------------------------------ G4 expiry

    public function test_expire_subscriptions_command_expires_ended_and_leaves_active(): void
    {
        $service = app(SubscriptionService::class);

        $ended = $service->subscribe(User::factory()->create(), SubscriptionPlan::BrandPro);
        $ended->forceFill(['ends_at' => now()->subDay()])->save();

        $active = $service->subscribe(User::factory()->create(), SubscriptionPlan::BrandPro);

        $cancelled = $service->subscribe(User::factory()->create(), SubscriptionPlan::BrandPro);
        $cancelled->forceFill(['status' => 'cancelled', 'ends_at' => now()->subDay()])->save();

        $this->artisan('trendstar:expire-subscriptions')
            ->assertOk()
            ->expectsOutputToContain('Expired 1 subscription(s).');

        $this->assertSame('expired', $ended->fresh()->status);
        $this->assertSame('active', $active->fresh()->status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }

    public function test_expire_subscriptions_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'trendstar:expire-subscriptions'));

        $this->assertCount(1, $events);
        $this->assertSame('45 1 * * *', $events->first()->expression);
    }

    // ------------------------------------------------- G1 failure signal

    public function test_stub_receipt_still_succeeds_by_default(): void
    {
        $receipt = (new NullBillingGateway)->charge(149900, 'BDT');

        $this->assertTrue($receipt->succeeded);
        $this->assertNull($receipt->failureReason);
        $this->assertFalse($receipt->live);
        $this->assertStringStartsWith('stub-', $receipt->reference);
    }

    public function test_successful_subscribe_records_a_succeeded_payment(): void
    {
        $subscription = app(SubscriptionService::class)
            ->subscribe(User::factory()->create(), SubscriptionPlan::BrandPro);

        $this->assertSame('succeeded', $subscription->payments()->first()->status);
    }

    public function test_failed_subscribe_creates_no_subscription_and_records_the_attempt(): void
    {
        $user = User::factory()->create();
        $service = new SubscriptionService($this->failingGateway());

        try {
            $service->subscribe($user, SubscriptionPlan::BrandPro);
            $this->fail('Expected SubscriptionPaymentFailedException.');
        } catch (SubscriptionPaymentFailedException $e) {
            $this->assertSame('card_declined', $e->failureReason);
        }

        $this->assertSame(0, Subscription::count());
        $this->assertFalse($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));

        $payment = SubscriptionPayment::first();
        $this->assertNotNull($payment);
        $this->assertSame('failed', $payment->status);
        $this->assertNull($payment->subscription_id);
        $this->assertSame($user->id, $payment->user_id);
        $this->assertSame(149900, $payment->amount_minor);
        $this->assertSame('fake', $payment->gateway);
        $this->assertSame('brand_pro', $payment->meta['plan']);
        $this->assertSame('card_declined', $payment->meta['failure_reason']);
    }

    public function test_failed_renew_leaves_the_subscription_untouched_and_records_the_attempt(): void
    {
        $user = User::factory()->create();
        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
        $subscription->forceFill(['cancel_at_period_end' => true])->save();
        $endsAt = $subscription->fresh()->ends_at;

        $service = new SubscriptionService($this->failingGateway('insufficient_funds'));

        try {
            $service->renew($subscription->fresh());
            $this->fail('Expected SubscriptionPaymentFailedException.');
        } catch (SubscriptionPaymentFailedException $e) {
            $this->assertSame('insufficient_funds', $e->failureReason);
        }

        $fresh = $subscription->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->ends_at->equalTo($endsAt));
        $this->assertTrue($fresh->cancel_at_period_end);

        $this->assertSame(2, SubscriptionPayment::count());
        $failed = SubscriptionPayment::where('status', 'failed')->first();
        $this->assertNotNull($failed);
        $this->assertSame($subscription->id, $failed->subscription_id);
        $this->assertSame('insufficient_funds', $failed->meta['failure_reason']);
    }

    public function test_failed_subscribe_over_http_shows_a_failure_flash_not_success(): void
    {
        $user = User::factory()->create();
        $this->app->instance(SubscriptionService::class, new SubscriptionService($this->failingGateway()));

        $this->actingAs($user)->post('/subscriptions', ['plan' => 'brand_pro'])
            ->assertRedirect(route('subscriptions.index'))
            ->assertSessionHas('error')
            ->assertSessionMissing('status');

        $this->assertSame(0, Subscription::count());

        $this->actingAs($user)->get('/subscriptions')
            ->assertOk()
            ->assertDontSee('Subscribed to Brand Pro.');
    }

    public function test_failed_renew_over_http_shows_a_failure_flash_not_success(): void
    {
        $user = User::factory()->create();
        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
        $endsAt = $subscription->ends_at;

        $this->app->instance(SubscriptionService::class, new SubscriptionService($this->failingGateway()));

        $this->actingAs($user)->post(route('subscriptions.renew', $subscription))
            ->assertRedirect(route('subscriptions.index'))
            ->assertSessionHas('error')
            ->assertSessionMissing('status');

        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt));
    }

    // ------------------------------------------------------------ G6 perks

    public function test_brand_pro_search_priority_orders_pro_campaigns_first_in_search(): void
    {
        $pro = User::factory()->create();
        app(SubscriptionService::class)->subscribe($pro, SubscriptionPlan::BrandPro);
        $plain = User::factory()->create();

        foreach ([[$pro, 'Searchterm Pro Campaign'], [$plain, 'Searchterm Plain Campaign']] as [$owner, $title]) {
            $campaign = new Campaign(['title' => $title, 'category' => 'food', 'status' => 'open']);
            $campaign->owner()->associate($owner)->save();
        }

        // The plain campaign is newer; search priority must still put the
        // Brand Pro campaign first.
        $this->get('/campaigns?q=Searchterm')
            ->assertOk()
            ->assertSeeInOrder(['Searchterm Pro Campaign', 'Searchterm Plain Campaign']);
    }

    public function test_creator_boost_search_priority_orders_boosted_creators_first_in_search(): void
    {
        $boosted = $this->creator(['display_name' => 'Searchterm Boosted', 'avg_views' => 1000, 'trend_score' => 60]);
        app(SubscriptionService::class)->subscribe($boosted->user, SubscriptionPlan::CreatorBoost);
        $this->creator(['display_name' => 'Searchterm Plain', 'avg_views' => 50000, 'trend_score' => 60]);

        $this->get('/creators?q=Searchterm')
            ->assertOk()
            ->assertSeeInOrder(['Searchterm Boosted', 'Searchterm Plain']);
    }

    public function test_boosted_creator_is_shown_first_in_campaign_matches(): void
    {
        $sponsor = User::factory()->create();
        app(SubscriptionService::class)->subscribe($sponsor, SubscriptionPlan::SponsorPremium, ['niche' => 'food']);

        // Top creator appears free with the stronger profile; the boosted
        // non-top creator must still be shown first (the paid perk).
        $this->creator(['display_name' => 'Top Match Creator', 'trend_score' => 95, 'avg_views' => 500000]);
        $paid = $this->creator(['display_name' => 'Boosted Match Creator', 'trend_score' => 70, 'avg_views' => 10000]);
        app(SubscriptionService::class)->subscribe($paid->user, SubscriptionPlan::CreatorBoost);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $names = collect($groups['primary'])->map(fn ($s) => $s->creator->display_name)->all();
        $this->assertSame(['Boosted Match Creator', 'Top Match Creator'], $names);
        $this->assertSame('Premium', $groups['primary'][0]->badge);
        $this->assertSame('Top', $groups['primary'][1]->badge);
    }

    public function test_priority_shortlist_perk_is_no_longer_promised(): void
    {
        $this->assertNotContains('Priority shortlist', SubscriptionPlan::BrandPro->perks());

        $this->actingAs(User::factory()->create())->get('/subscriptions')
            ->assertOk()
            ->assertDontSee('Priority shortlist');
    }

    // ------------------------------------------------------------ G7b seed

    public function test_seeder_uses_the_sponsor_premium_plan_code(): void
    {
        $this->seed(TrendstarSettingsSeeder::class);

        $this->assertDatabaseHas('subscription_plans', ['code' => 'sponsor_premium', 'price_minor' => 99900]);
        $this->assertDatabaseMissing('subscription_plans', ['code' => 'sponsor_premium_niche']);
    }
}
