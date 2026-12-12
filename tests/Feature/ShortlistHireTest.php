<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Deal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class ShortlistHireTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function setupPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, 5000);

        // The hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');

        return [$brand, $creator, $campaign, $application];
    }

    public function test_owner_can_shortlist_an_application(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/shortlist")->assertRedirect();
        $this->assertSame('shortlisted', $application->fresh()->status);
    }

    public function test_non_owner_cannot_shortlist(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();
        $other = $this->makeUser('Other', 'o@example.com', Mode::Brand);

        $this->actingAs($other)->post("/campaigns/{$campaign->id}/applications/{$application->id}/shortlist")->assertForbidden();
        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_owner_can_reject_an_application(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/reject")->assertRedirect();
        $this->assertSame('rejected', $application->fresh()->status);
    }

    public function test_hire_creates_deal_addons_deliverables_and_chat(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront'])
            ->assertRedirect();

        $deal = Deal::first();
        $this->assertNotNull($deal);
        $this->assertSame('awaiting_escrow', $deal->status);
        $this->assertSame(500000, $deal->amount_minor);
        $this->assertTrue($deal->guarantee_applies);
        $this->assertSame('hired', $application->fresh()->status);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame($deal->id, $deal->conversation->deal_id);
        $this->assertTrue($deal->deliverables()->exists());
    }

    public function test_hire_with_usage_addon_prices_it_into_the_deal(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", [
            'addons' => [['code' => 'usage_1_month']],
            'milestone_mode' => 'full_upfront',
        ])->assertRedirect();

        $deal = Deal::first();
        $this->assertSame(125000, $deal->addons_amount_minor); // +25% of BDT 5,000
        $this->assertSame(625000, $deal->amount_minor);
        $this->assertDatabaseHas('deal_addons', ['deal_id' => $deal->id, 'code' => 'usage_1_month', 'amount_minor' => 125000]);
    }

    public function test_second_deal_for_the_same_pair_has_no_guarantee(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();
        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront']);

        $campaign2 = $this->makeCampaign($brand, ['title' => 'Second campaign']);
        $application2 = $this->applyTo($creator, $campaign2, 5000);
        $this->actingAs($brand)->post("/campaigns/{$campaign2->id}/applications/{$application2->id}/hire", ['milestone_mode' => 'full_upfront']);

        $this->assertFalse(Deal::latest('id')->first()->guarantee_applies);
    }

    public function test_hire_with_split_milestones_creates_two_fifty_percent_milestones(): void
    {
        [$brand, $creator, $campaign, $application] = $this->setupPair();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'split_50_50'])->assertRedirect();

        $deal = Deal::first();
        $this->assertSame('split_50_50', $deal->milestone_mode);
        $this->assertCount(2, $deal->milestones);
        $this->assertSame(250000, $deal->milestones[0]->amount_minor);
        $this->assertSame(250000, $deal->milestones[1]->amount_minor);
    }
}
