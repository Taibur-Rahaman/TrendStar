<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class DealsMoneyAuditFixTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function pair(int $rateBdt = 3000): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);

        return [$brand, $creator];
    }

    public function test_awaiting_escrow_deal_shows_estimated_split_not_zero(): void
    {
        [$brand, $creator] = $this->pair();
        $campaign = $this->makeCampaign($brand);
        $deal = $this->hireDeal($this->applyTo($creator, $campaign, 3000));

        $this->actingAs($brand)->get("/deals/{$deal->id}")
            ->assertOk()
            ->assertSee('Estimated')
            ->assertSee('BDT 900')
            ->assertSee('BDT 2,100')
            ->assertSee('10% cashback may apply');

        // Display-only proof: the stored split is still 0 pre-approval.
        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'commission_minor' => 0,
            'creator_net_minor' => 0,
        ]);
    }

    public function test_funded_deal_shows_estimated_split(): void
    {
        [$brand, $creator] = $this->pair();
        $deal = $this->fundedDeal($brand, $creator, 3000);

        $this->actingAs($brand)->get("/deals/{$deal->id}")
            ->assertOk()
            ->assertSee('Estimated')
            ->assertSee('BDT 900')
            ->assertSee('BDT 2,100');

        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'commission_minor' => 0,
            'creator_net_minor' => 0,
        ]);
    }

    public function test_approved_first_deal_shows_final_split_without_estimated(): void
    {
        [$brand, $creator] = $this->pair();
        $deal = $this->approvedDeal($brand, $creator, 3000);

        $this->actingAs($brand)->get("/deals/{$deal->id}")
            ->assertOk()
            ->assertSee('BDT 900')
            ->assertSee('BDT 2,100')
            ->assertDontSee('Estimated');

        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'commission_minor' => 90000,
            'creator_net_minor' => 210000,
        ]);
    }

    public function test_second_deal_approval_shows_cashback_net_not_projection(): void
    {
        [$brand, $creator] = $this->pair();
        $this->approvedDeal($brand, $creator, 3000);
        $second = $this->approvedDeal($brand, $creator, 3000);

        $this->actingAs($brand)->get("/deals/{$second->id}")
            ->assertOk()
            ->assertSee('BDT 900')
            ->assertSee('BDT 2,400')
            ->assertDontSee('Estimated');

        $this->assertDatabaseHas('deals', [
            'id' => $second->id,
            'cashback_minor' => 30000,
            'creator_net_minor' => 240000,
        ]);
    }

    public function test_payout_page_buttons_have_distinct_labels(): void
    {
        [$brand, $creator] = $this->pair();
        $deal = $this->approvedDeal($brand, $creator, 3000);

        $body = $this->actingAs($creator)->get("/deals/{$deal->id}/payout")
            ->assertOk()
            ->assertSee('Add payout method')
            ->assertSee('Save payout method')
            ->getContent();

        $this->assertSame(1, substr_count($body, 'Save payout method'));
        $this->assertSame(1, substr_count($body, 'Add payout method'));
    }

    public function test_disputes_create_dropdown_shows_human_readable_status(): void
    {
        [$brand, $creator] = $this->pair();
        $campaign = $this->makeCampaign($brand);
        $this->hireDeal($this->applyTo($creator, $campaign, 3000));

        $this->actingAs($brand)->get('/brand/disputes/create')
            ->assertOk()
            ->assertSee('Awaiting escrow')
            ->assertDontSee('awaiting_escrow');
    }
}
