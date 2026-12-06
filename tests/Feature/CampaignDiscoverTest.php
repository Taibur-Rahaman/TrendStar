<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class CampaignDiscoverTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_search_by_text_finds_matching_campaign(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $this->makeCampaign($brand, ['title' => 'Spicy Biryani Reel']);
        $this->makeCampaign($brand, ['title' => 'Tech Unboxing']);

        $this->get('/campaigns?q=Biryani')->assertOk()->assertSee('Spicy Biryani Reel')->assertDontSee('Tech Unboxing');
    }

    public function test_category_filter(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $this->makeCampaign($brand, ['title' => 'Food One', 'category' => 'food']);
        $this->makeCampaign($brand, ['title' => 'Tech One', 'category' => 'tech']);

        $this->get('/campaigns?category=tech')->assertOk()->assertSee('Tech One')->assertDontSee('Food One');
    }

    public function test_budget_max_filter_excludes_expensive_campaigns(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $this->makeCampaign($brand, ['title' => 'Cheap', 'budget_max_minor' => 500000]);
        $this->makeCampaign($brand, ['title' => 'Pricey', 'budget_max_minor' => 5000000]);

        $this->get('/campaigns?budget_max=6000')->assertOk()->assertSee('Cheap')->assertDontSee('Pricey');
    }
}
