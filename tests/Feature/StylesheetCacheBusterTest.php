<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Stylesheet cache-buster (2026-12-10): the 0d2b3646 dashboard refine shipped
 * new CSS, but browsers kept serving the old cached stylesheet because the
 * layout linked trendstar.css with a never-changing ?v=1 query. Bumping the
 * version forces a refetch after each deploy that ships new CSS. These tests
 * pin the current version so a future CSS change that forgets the bump is
 * caught here instead of in a live browser.
 *
 * Bumped ?v=2 → ?v=3 (2026-12-13): the eye-toggle fix (277039f1) shipped new
 * CSS, but the owner's Chrome kept serving the old stylesheet for the exact
 * ?v=2 URL — its per-URL cache predated the 12 Dec CDN purge, and the
 * automation's hard refresh does not bust it on macOS. A fresh version
 * forces every browser to fetch the new file.
 */
class StylesheetCacheBusterTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_guest_pages_link_the_stylesheet_with_the_current_version(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('css/trendstar.css?v=3', false)
            ->assertDontSee('css/trendstar.css?v=2', false);
    }

    public function test_dashboard_links_the_stylesheet_with_the_current_version(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('css/trendstar.css?v=3', false)
            ->assertDontSee('css/trendstar.css?v=2', false);
    }
}
