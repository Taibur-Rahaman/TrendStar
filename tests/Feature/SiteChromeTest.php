<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Site chrome (audit-fix program, 2026-12-10): the live audit found three
 * site-wide chrome defects — labels and values running together
 * ("AvailableBDT 0", "Demo Creator QACreator mode", "TrendStar fee30%",
 * "Favourites ☆Dashboard"), the top-bar search truncated by the
 * Creator/Brand toggle ("Search crea…"), and duplicate search boxes on
 * /creators, /campaigns and /ugc (header search + the page's own search).
 *
 * The spacing fix is whitespace in the shared markup (app-shell, dashboard
 * wallet rows, settings note): the CSS gaps already exist, but adjacent
 * inline elements with no whitespace between them run together whenever
 * the current stylesheet is not applied (stale cache), which is exactly
 * what the audit saw. These tests pin the whitespace in the rendered HTML
 * so a future edit that drops it fails here instead of in a live browser.
 */
class SiteChromeTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_list_pages_have_exactly_one_search_box(): void
    {
        // /creators: the header search is gone; the Livewire grid's own
        // search ("Name, niche or city") is the page's only search.
        $this->get('/creators')->assertOk()
            ->assertDontSee('class="top-search"', false)
            ->assertSee('Name, niche or city', false);

        // /campaigns: the header search is gone; the filter bar's search
        // ("Search campaigns") is the page's only search.
        $this->get('/campaigns')->assertOk()
            ->assertDontSee('class="top-search"', false)
            ->assertSee('placeholder="Search campaigns"', false);

        // /ugc: the header search is gone; the library's own search
        // ("Search videos") is the page's only search.
        $this->get('/ugc')->assertOk()
            ->assertDontSee('class="top-search"', false)
            ->assertSee('placeholder="Search videos"', false);
    }

    public function test_header_search_stays_on_pages_without_their_own_search(): void
    {
        // The homepage has no page search of its own, so the header
        // search must still be there.
        $this->get('/')->assertOk()->assertSee('class="top-search"', false);
    }

    public function test_label_and_value_are_separated_in_the_shared_chrome(): void
    {
        $creator = $this->makeUser('Demo Creator QA', 'creator@example.com', Mode::Creator);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        // Sidebar profile card: name and "Creator mode" were one run-on
        // string ("Demo Creator QACreator mode").
        $this->assertMatchesRegularExpression(
            '/Demo Creator QA<\/span>\s+<span class="xs mute">Creator mode<\/span>/',
            $html
        );

        // Wallet card: "TrendStar WalletCREATOR" and "Demo Creator QAEscrow".
        $this->assertMatchesRegularExpression(
            '/TrendStar Wallet<\/span>\s+<span class="wc-badge">CREATOR<\/span>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/Demo Creator QA<\/span>\s+<span>Escrow/',
            $html
        );

        // Wallet breakdown row: "TrendStar fee30%".
        $this->assertMatchesRegularExpression(
            '/TrendStar fee<\/span>\s+<span class="num">30%<\/span>/',
            $html
        );

        // Favourites row: the star icon and the label were joined
        // ("☆Dashboard").
        $this->assertMatchesRegularExpression('/<\/svg>\s+Dashboard<\/a>/', $html);

        // Settings language note: the globe icon and the text were joined.
        $settings = $this->actingAs($creator)->get('/settings')->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<\/svg>\s+<span>TrendStar is in English/',
            $settings
        );
    }

    public function test_top_bar_search_keeps_a_minimum_width_and_the_toggle_shrinks_first(): void
    {
        $css = file_get_contents(base_path('public/css/trendstar.css'));

        // The search field holds a fixed minimum width instead of being
        // squeezed by the toggle.
        $this->assertStringContainsString('.top .search{min-width:240px}', $css);
        $this->assertStringContainsString('.top .top-search{min-width:220px}', $css);

        // On narrower bars the mode toggle collapses to icons and the
        // language pill hides, so the search keeps its width.
        $this->assertStringContainsString('.mode button{font-size:0', $css);
        $this->assertStringContainsString('.top .lang-pill{display:none}', $css);

        // The search is still rendered in the app shell, for both modes.
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertSee('placeholder="Search campaigns"', false);

        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('placeholder="Search creators"', false);
    }
}
