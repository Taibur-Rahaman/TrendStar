<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Brief 7: markup the phone layout depends on. The layout itself was checked
 * in a headless Chromium phone emulator; these tests stop the hooks from
 * silently disappearing.
 */
class MobileLayoutTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_app_shell_has_a_phone_menu_for_both_modes(): void
    {
        foreach ([Mode::Creator, Mode::Brand] as $mode) {
            $user = $this->makeUser('Phone '.$mode->value, $mode->value.'@example.com', $mode);

            $this->actingAs($user)->get('/dashboard')->assertOk()
                ->assertSee('aria-controls="app-nav"', false)
                ->assertSee('data-nav-open', false)
                ->assertSee('id="app-nav"', false)
                ->assertSee('aria-label="Close menu"', false)
                ->assertSee('class="nav-scrim"', false);
        }
    }

    public function test_brand_post_button_keeps_an_accessible_name_when_it_becomes_icon_only(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('class="btn or post-btn"', false)
            ->assertSee('aria-label="Post campaign"', false);
    }

    public function test_guest_header_keeps_log_in_reachable_and_marks_the_search_row(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('class="btn tx keep" href="'.route('login').'"', false)
            ->assertSee('class="top-search"', false);
    }

    public function test_filter_bars_are_marked_for_the_phone_layout(): void
    {
        $this->get('/campaigns')->assertOk()->assertSee('filter-bar', false);
        $this->get('/creators')->assertOk()->assertSee('filter-search', false);
    }

    public function test_pages_send_a_mobile_viewport(): void
    {
        $this->get('/')->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false);
    }

    public function test_wallet_cards_use_the_responsive_kpi_grid(): void
    {
        $user = $this->makeUser('Wallet User', 'w@example.com');

        $this->actingAs($user)->get('/wallet')->assertOk()
            ->assertSee('<div class="k4">', false)
            ->assertDontSee('grid-template-columns:repeat(4,1fr)', false);
    }

    public function test_open_drawer_hides_the_header_menu_button(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // The hide rule must live inside the phone breakpoint, next to the
        // other .nav-open drawer rules, so desktop is unchanged.
        $phone = substr($css, strpos($css, '@media (max-width:720px){'));
        $this->assertStringContainsString('.nav-open .menu-btn{visibility:hidden}', $phone);

        // The drawer itself still opens, and the button stays in the DOM
        // (hidden by visibility, not removed) with its close paths intact.
        $this->assertStringContainsString('.nav-open .side{transform:none;visibility:visible}', $phone);
        $this->assertStringContainsString('.menu-btn,.side-head,.nav-scrim{display:none}', $css);
    }

    public function test_phone_only_rules_stay_inside_the_phone_breakpoint(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // Outside any media query, the drawer parts are hidden and the
        // guest "Log in" link keeps its desktop behaviour.
        $top = substr($css, 0, strpos($css, '@media (max-width:720px){'."\n"));
        $this->assertStringNotContainsString('.top .tx.keep', $top);
        $this->assertStringContainsString('.menu-btn,.side-head,.nav-scrim{display:none}', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width:720px\)\{\n  \.top \.tx\.keep\{display:inline-flex\}/', $css);
        $this->assertStringContainsString('.ro-stats{grid-template-columns:1fr 1fr!important}', $css);
    }

    public function test_desktop_sidebar_is_an_icon_rail_that_expands_on_hover(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // The rail rules live in their own desktop-only breakpoint, so the
        // phone drawer is untouched by them.
        $desktop = substr($css, strpos($css, '@media (min-width:721px){'));
        $this->assertStringContainsString('.side{width:64px', $desktop);
        $this->assertStringContainsString('.side:hover,.side:focus-within{width:248px', $desktop);
        // Labels, group headings, profile card, menu search and favourite
        // stars stay hidden until the rail expands (hover or keyboard).
        $this->assertStringContainsString('.side .nav-lbl,.side .cap,.side .side-profile,.side .nav-search-wrap,.side .fav-star{display:none}', $desktop);
        $this->assertStringContainsString('.side:hover .fav-star,.side:focus-within .fav-star{display:grid}', $desktop);
    }

    public function test_phone_drawer_rules_still_hold_and_top_bar_extras_hide_on_phones(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        $phone = substr($css, strpos($css, '@media (max-width:720px){'));
        $this->assertStringContainsString('.side{display:flex;position:fixed', $phone);
        $this->assertStringContainsString('.menu-btn{display:grid}', $phone);
        $this->assertStringContainsString('.top .bal-card,.top .lang-pill{display:none}', $phone);
        $this->assertStringContainsString('.dash-cols{grid-template-columns:1fr}', $phone);
        $this->assertStringContainsString('.stat-row{grid-template-columns:1fr 1fr}', $phone);
        $this->assertStringContainsString('.prof-grid{grid-template-columns:1fr}', $phone);
    }
}
