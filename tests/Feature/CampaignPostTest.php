<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignPostTest extends TestCase
{
    use RefreshDatabase;

    private function brand(): User
    {
        return User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
    }

    private function payload(): array
    {
        return [
            'title' => 'Summer Food Reel',
            'brief' => 'A fun summer food reel.',
            'category' => 'food',
            'video_types' => ['reel'],
            'budget_min' => 5000,
            'budget_max' => 9000,
            'deliverables' => ['1 Reel', '3 Stories'],
        ];
    }

    public function test_brand_mode_can_post_a_campaign(): void
    {
        $response = $this->actingAs($this->brand())->post('/campaigns', $this->payload());

        $response->assertRedirect();
        $this->assertDatabaseHas('campaigns', ['title' => 'Summer Food Reel', 'category' => 'food', 'budget_min_minor' => 500000, 'budget_max_minor' => 900000, 'status' => 'open']);
        $this->assertSame(['reel'], Campaign::first()->video_types);
    }

    public function test_creator_mode_cannot_post_a_campaign(): void
    {
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);

        $this->actingAs($creator)->post('/campaigns', $this->payload())->assertForbidden();
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_guest_must_log_in_to_post(): void
    {
        $this->post('/campaigns', $this->payload())->assertRedirect('/login');
    }

    public function test_posting_requires_a_title(): void
    {
        $payload = $this->payload();
        unset($payload['title']);

        $this->actingAs($this->brand())->post('/campaigns', $payload)->assertSessionHasErrors('title');
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_budget_max_must_not_be_below_budget_min(): void
    {
        $payload = $this->payload();
        $payload['budget_max'] = 1000;

        $this->actingAs($this->brand())->post('/campaigns', $payload)->assertSessionHasErrors('budget_max');
        $this->assertDatabaseCount('campaigns', 0);
    }
}
