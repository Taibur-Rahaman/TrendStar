<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CampaignApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function campaignFor(User $owner, string $status = 'open'): Campaign
    {
        $c = new Campaign(['title' => 'Test campaign', 'category' => 'food', 'budget_min_minor' => 500000, 'budget_max_minor' => 900000, 'status' => $status]);
        $c->owner()->associate($owner)->save();

        return $c;
    }

    public function test_user_cannot_apply_to_own_campaign_even_in_creator_mode(): void
    {
        $owner = User::create(['name' => 'Brand Owner', 'email' => 'o@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);
        $campaign = $this->campaignFor($owner);

        $this->actingAs($owner)->post("/campaigns/{$campaign->id}/apply", ['quoted_rate' => 5000])->assertForbidden();
        $this->actingAs($owner)->get("/campaigns/{$campaign->id}")->assertSee('This is your campaign');
        $this->assertDatabaseCount('campaign_applications', 0);
    }

    public function test_other_user_can_apply_once(): void
    {
        $owner = User::create(['name' => 'Brand Owner', 'email' => 'o@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $campaign = $this->campaignFor($owner);

        $this->actingAs($creator)->post("/campaigns/{$campaign->id}/apply", ['quoted_rate' => 7000, 'message' => 'Hi'])
            ->assertRedirect("/campaigns/{$campaign->id}");
        $this->assertDatabaseHas('campaign_applications', ['user_id' => $creator->id, 'quoted_rate_minor' => 700000]);
        $this->assertSame(Mode::Creator, $creator->fresh()->active_mode);

        $this->actingAs($creator)->post("/campaigns/{$campaign->id}/apply", ['quoted_rate' => 7000])->assertForbidden();
    }

    public function test_guest_must_log_in_to_apply(): void
    {
        $owner = User::create(['name' => 'Brand Owner', 'email' => 'o@example.com', 'password' => 'secret123A']);
        $campaign = $this->campaignFor($owner);

        $this->post("/campaigns/{$campaign->id}/apply", ['quoted_rate' => 7000])->assertRedirect('/login');
    }

    public function test_closed_campaign_rejects_applications(): void
    {
        $owner = User::create(['name' => 'Brand Owner', 'email' => 'o@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $campaign = $this->campaignFor($owner, 'closed');

        $this->actingAs($creator)->post("/campaigns/{$campaign->id}/apply", ['quoted_rate' => 7000])->assertForbidden();
    }

    public function test_deal_cannot_have_the_same_user_on_both_sides(): void
    {
        $user = User::create(['name' => 'Self', 'email' => 's@example.com', 'password' => 'secret123A']);

        $this->expectException(InvalidArgumentException::class);
        Deal::create(['reference' => 'TS-1', 'brand_user_id' => $user->id, 'creator_user_id' => $user->id, 'title' => 'x', 'amount_minor' => 1000]);
    }
}
