<?php

namespace Tests\Feature;

use Database\Seeders\DemoMarketplaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_homepage_is_a_marketplace(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('Hire creators by')
            ->assertSee('Top creators this week')
            ->assertSee('Live campaigns')
            ->assertSee('How TrendStar works')
            ->assertSee('Join as creator')
            ->assertSee('Hire creators')
            ->assertSee('Beauty')->assertSee('Food')->assertSee('Tech')->assertSee('Fashion')
            ->assertSee('Nusrat Jahan')
            ->assertSee('Northwind Tea');
    }

    public function test_pages_contain_no_bengali_script_and_no_referral_wording(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        foreach (['/', '/creators', '/campaigns', '/login', '/register'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', $html, "Bengali script found on {$url}");
            $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $html, "Emoji found on {$url}");
            $this->assertStringNotContainsStringIgnoringCase('referral', $html, "Referral wording found on {$url}");
        }
    }

    public function test_creator_discovery_filters_by_category(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        $this->get('/creators?category=tech')
            ->assertOk()
            ->assertSee('Tanvir Hasan')
            ->assertDontSee('Raisa Karim');
    }
}
