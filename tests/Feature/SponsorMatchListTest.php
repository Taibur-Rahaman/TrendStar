<?php

namespace Tests\Feature;

use App\Domain\Subscriptions\SponsorMatchService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Models\BrandProfile;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorMatchListTest extends TestCase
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

    private function sponsor(?string $niche = 'food', ?string $brandCategory = null): User
    {
        $user = User::factory()->create();

        if ($brandCategory !== null) {
            $brand = new BrandProfile(['company_name' => 'Test Brand', 'category' => $brandCategory]);
            $brand->user()->associate($user)->save();
        }

        app(SubscriptionService::class)->subscribe(
            $user,
            SubscriptionPlan::SponsorPremium,
            $niche !== null ? ['niche' => $niche] : [],
        );

        return $user;
    }

    public function test_top_creators_appear_free_without_a_boost(): void
    {
        $sponsor = $this->sponsor();
        $top = $this->creator(['display_name' => 'Top Food Creator', 'trend_score' => 91]);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $names = collect($groups['primary'])->map(fn ($s) => $s->creator->display_name)->all();
        $this->assertContains('Top Food Creator', $names);
        $this->assertSame('Top', collect($groups['primary'])->firstWhere('creator.id', $top->id)->badge);
    }

    public function test_paid_non_top_creators_appear(): void
    {
        $sponsor = $this->sponsor();
        $paid = $this->creator(['display_name' => 'Paid Food Creator', 'trend_score' => 70]);
        app(SubscriptionService::class)->subscribe($paid->user, SubscriptionPlan::CreatorBoost);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $names = collect($groups['primary'])->map(fn ($s) => $s->creator->display_name)->all();
        $this->assertContains('Paid Food Creator', $names);
        $this->assertSame('Premium', collect($groups['primary'])->firstWhere('creator.id', $paid->id)->badge);
    }

    public function test_neither_top_nor_paid_creators_do_not_appear(): void
    {
        $sponsor = $this->sponsor();
        $this->creator(['display_name' => 'Hidden Food Creator', 'trend_score' => 70]);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $names = collect($groups['primary'])->map(fn ($s) => $s->creator->display_name)->all();
        $this->assertNotContains('Hidden Food Creator', $names);
    }

    public function test_top_and_paid_creator_shows_top_badge(): void
    {
        $sponsor = $this->sponsor();
        $both = $this->creator(['display_name' => 'Top Paid Creator', 'trend_score' => 95]);
        app(SubscriptionService::class)->subscribe($both->user, SubscriptionPlan::CreatorBoost);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $this->assertSame('Top', collect($groups['primary'])->firstWhere('creator.id', $both->id)->badge);
    }

    public function test_matches_group_primary_before_adjacent(): void
    {
        $sponsor = $this->sponsor();
        $this->creator(['display_name' => 'Primary Food Star', 'trend_score' => 90]);
        $this->creator(['display_name' => 'Adjacent Home Star', 'category' => 'home', 'niche_label' => 'Home & Living', 'trend_score' => 88]);

        $this->actingAs($sponsor)->get('/sponsor/matches')
            ->assertOk()
            ->assertSee('Smart Match')
            ->assertSee('Primary niche')
            ->assertSee('Adjacent niches')
            ->assertSeeInOrder(['Primary Food Star', 'Adjacent Home Star']);
    }

    public function test_non_member_sees_the_upgrade_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/sponsor/matches')
            ->assertOk()
            ->assertSee('Sponsor Premium')
            ->assertSee('Join Sponsor Premium');
    }

    public function test_niche_falls_back_to_brand_profile_category(): void
    {
        $sponsor = $this->sponsor(niche: null, brandCategory: 'food');
        $this->creator(['display_name' => 'Fallback Food Creator', 'trend_score' => 92]);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        $names = collect($groups['primary'])->map(fn ($s) => $s->creator->display_name)->all();
        $this->assertContains('Fallback Food Creator', $names);
    }

    public function test_suggestion_dto_carries_no_paid_flag(): void
    {
        $sponsor = $this->sponsor();
        $paid = $this->creator(['display_name' => 'Paid Food Creator', 'trend_score' => 70]);
        app(SubscriptionService::class)->subscribe($paid->user, SubscriptionPlan::CreatorBoost);

        $groups = app(SponsorMatchService::class)->suggestionsFor($sponsor);

        foreach (array_merge($groups['primary'], $groups['adjacent']) as $suggestion) {
            $this->assertArrayNotHasKey('paid', $suggestion->toArray());
            $this->assertFalse(property_exists($suggestion, 'paid'));
        }
        $this->assertNotEmpty($groups['primary']);
    }
}
