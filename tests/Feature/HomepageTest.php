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

    /** WS-5C §5.12: category chips keep the typed search text. */
    public function test_category_chips_carry_the_typed_search_text(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        $html = $this->get('/?q=foo')->assertOk()->getContent();

        foreach (array_keys(config('trendstar.categories')) as $category) {
            $this->assertStringContainsString(
                'href="'.e(route('creators.index', ['category' => $category, 'q' => 'foo'])).'"',
                $html,
                "Category chip {$category} drops the search text."
            );
        }

        // The "All" chip and the campaign chips are unchanged.
        $this->assertStringContainsString('href="'.route('home').'"', $html);
    }

    /** WS-5C §5.12: with no search typed, chips carry no q parameter. */
    public function test_category_chips_without_a_search_have_no_q_param(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(
            'href="'.e(route('creators.index', ['category' => 'food'])).'"',
            $html
        );
    }

    /**
     * Chip-carry-q fix: typed-but-unsubmitted search text never reaches the
     * server, so the chip href alone cannot carry it. The homepage must mark
     * the category chips and ship the script that syncs each chip's q from
     * the top-bar search input as the visitor types (empty box removes q).
     */
    public function test_category_chips_sync_typed_search_text_client_side(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);

        $html = $this->get('/')->assertOk()->getContent();

        foreach (array_keys(config('trendstar.categories')) as $category) {
            $this->assertStringContainsString(
                'data-chip-category="'.$category.'"',
                $html,
                "Category chip {$category} is not marked for typed-search sync."
            );
        }

        // The sync reads the top-bar input and rewrites the chip q param.
        $this->assertStringContainsString(
            'document.querySelector(\'.top-search input[name="q"]\')',
            $html
        );
        $this->assertStringContainsString(
            'document.querySelectorAll(\'[data-chip-category]\')',
            $html
        );
        $this->assertStringContainsString("input.addEventListener('input', sync)", $html);
        $this->assertStringContainsString("url.searchParams.set('q', q)", $html);
        $this->assertStringContainsString("url.searchParams.delete('q')", $html);
    }
}
