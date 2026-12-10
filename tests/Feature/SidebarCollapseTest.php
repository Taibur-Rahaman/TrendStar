<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Collapse sidebar (owner request, 2026-12-10, screenshot): a "Collapse
 * sidebar" button at the very bottom of the shared sidebar (after Log
 * out), on every page that uses the app shell. Clicking it pins the rail
 * to the 64px icon-only width and disables hover expansion until clicked
 * again; the label flips to "Expand sidebar" and the choice persists in
 * localStorage. The toggle itself is client-side JS, so these tests pin
 * the server-rendered markup and the script hook; the live click is a
 * manual Chrome check after deploy.
 */
class SidebarCollapseTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_brand_dashboard_renders_collapse_sidebar_button(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('data-side-collapse', $html);
        $this->assertStringContainsString('Collapse sidebar', $html);
        $this->assertStringContainsString('aria-label="Collapse sidebar"', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*data-side-collapse[^>]*aria-expanded="true"/', $html);
        // Button sits after Log out, at the very bottom of the nav.
        $this->assertMatchesRegularExpression('/Log out.*data-side-collapse/s', $html);
        // The localStorage persistence hook is present.
        $this->assertStringContainsString('trendstar:side-collapsed', $html);
    }

    public function test_creator_dashboard_renders_collapse_sidebar_button(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('data-side-collapse', $html);
        $this->assertStringContainsString('Collapse sidebar', $html);
        $this->assertStringContainsString('aria-label="Collapse sidebar"', $html);
    }

    public function test_collapse_button_has_both_state_icons(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*data-side-collapse[^>]*>/', $html);
        $this->assertStringContainsString('ic-collapse', $html);
        $this->assertStringContainsString('ic-expand', $html);
        // The collapsed-state CSS rules ship with the page's stylesheet.
        $css = file_get_contents(public_path('css/trendstar.css'));
        $this->assertStringContainsString('body.side-collapsed .side', $css);
        $this->assertStringContainsString('.side-collapse-btn{display:none}', $css);
    }
}
