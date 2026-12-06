<?php

namespace Tests\Feature;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandProPerksTest extends TestCase
{
    use RefreshDatabase;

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

    private function campaign(User $owner, string $title): Campaign
    {
        $campaign = new Campaign([
            'title' => $title,
            'category' => 'food',
            'status' => 'open',
        ]);
        $campaign->owner()->associate($owner)->save();

        return $campaign;
    }

    public function test_featured_campaign_appears_first(): void
    {
        $pro = User::factory()->create();
        app(SubscriptionService::class)->subscribe($pro, SubscriptionPlan::BrandPro);
        $plain = User::factory()->create();

        $this->campaign($pro, 'Featured Pro Campaign');
        $this->campaign($plain, 'Plain Campaign');

        $this->get('/campaigns')
            ->assertOk()
            ->assertSee('Featured')
            ->assertSeeInOrder(['Featured Pro Campaign', 'Plain Campaign']);
    }

    public function test_analytics_page_is_gated_for_non_pro_brands(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/brand/analytics')
            ->assertOk()
            ->assertSee('Brand Pro')
            ->assertSee('Upgrade to Brand Pro');

        $pro = User::factory()->create();
        app(SubscriptionService::class)->subscribe($pro, SubscriptionPlan::BrandPro);

        $this->actingAs($pro)->get('/brand/analytics')
            ->assertOk()
            ->assertSee('Total spend')
            ->assertDontSee('Upgrade to Brand Pro');
    }

    public function test_analytics_reports_spend_and_cost_per_thousand_views(): void
    {
        $brand = User::factory()->create();
        app(SubscriptionService::class)->subscribe($brand, SubscriptionPlan::BrandPro);

        foreach (['Creator One', 'Creator Two'] as $i => $name) {
            $creator = $this->creator(['display_name' => $name, 'avg_views' => 100000]);
            Deal::create([
                'reference' => 'TS-TEST-'.($i + 1),
                'brand_user_id' => $brand->id,
                'creator_user_id' => $creator->user_id,
                'title' => 'Deal with '.$name,
                'amount_minor' => 1000000,
                'currency' => 'BDT',
                'status' => 'completed',
                'paid_out_at' => now(),
            ]);
        }

        $this->actingAs($brand)->get('/brand/analytics')
            ->assertOk()
            ->assertSee('BDT 20,000')
            ->assertSee('BDT 100')
            ->assertSee('100,000');
    }

    public function test_boosted_creator_appears_first_despite_fewer_views(): void
    {
        $boosted = $this->creator(['display_name' => 'Boosted Low Views', 'avg_views' => 1000, 'trend_score' => 60]);
        app(SubscriptionService::class)->subscribe($boosted->user, SubscriptionPlan::CreatorBoost);
        $this->creator(['display_name' => 'Plain High Views', 'avg_views' => 50000, 'trend_score' => 60]);

        $this->get('/creators')
            ->assertOk()
            ->assertSee('Featured')
            ->assertSeeInOrder(['Boosted Low Views', 'Plain High Views']);
    }
}
