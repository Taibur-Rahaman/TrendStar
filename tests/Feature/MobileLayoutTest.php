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

    /**
     * Phone layout fixes (2026-12-13, headless phone check): F1 — a clipping
     * list row is one non-wrapping flex row; at 390px its fixed right block
     * (rate + timestamp + chevron, ~267px) leaves the title column ~50px
     * wide, so the title overflows into the rate ("CampalgnBDT 25 per 1,000
     * views"). The row stacks at <=480px instead: title block full-width
     * on line 1, money + meta on line 2. F2 — the hero's two buttons are
     * one non-wrapping row whose combined width exceeds the 360px hero
     * content width, so the second button is clipped by .hero's
     * overflow:hidden. The row wraps at <=480px instead.
     *
     * Feature tests cannot render a phone viewport: the stacking/wrapping
     * is proven by the CSS + markup pairing here, and the headless check
     * re-runs after the fix to confirm visually.
     */
    public function test_clipping_list_rows_stack_inside_the_480px_breakpoint(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // The stack rules live inside the phone breakpoint, next to the
        // other 480px rules, so desktop is unchanged.
        $phone = substr($css, strpos($css, '@media (max-width:480px){'));
        $this->assertStringContainsString('.clip-list .irow{flex-wrap:wrap}', $phone);
        $this->assertStringContainsString('.clip-list .irow>.f1{flex:1 1 100%}', $phone);
        $this->assertStringContainsString('.clip-list .irow-side{flex:1 1 auto;text-align:left}', $phone);

        // The money block keeps its desktop shape outside the breakpoint:
        // fixed, right-aligned (moved out of the inline style so the
        // breakpoint override can beat it — inline styles always win).
        $this->assertStringContainsString('.irow-side{text-align:right;flex:none}', $css);

        // The phone rules do not leak above the breakpoint.
        $top = substr($css, 0, strpos($css, '@media (max-width:480px){'));
        $this->assertStringNotContainsString('.clip-list', $top);
        $this->assertStringNotContainsString('.hero-cta', $top);
    }

    public function test_clipping_campaigns_list_carries_the_phone_stack_hooks(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $this->postClippingCampaign($brand);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('class="glass panel clip-list"', false)
            ->assertSee('class="irow-side"', false)
            ->assertSee('DEMO Clipping Campaign — QA')
            ->assertSee('BDT 25 per 1,000 views')
            ->assertSee('Budget BDT 600');
    }

    public function test_clipping_deals_list_carries_the_phone_stack_hooks(): void
    {
        [$brand, $creator, $deal] = $this->postedClippingDeal();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('class="glass panel clip-list"', false)
            ->assertSee('class="irow-side"', false)
            ->assertSee($deal->reference)
            ->assertSee('DEMO Clipping Campaign — QA')
            ->assertSee('Earned BDT 0');

        $this->actingAs($creator)->get('/clipping/deals')->assertOk()
            ->assertSee('class="glass panel clip-list"', false)
            ->assertSee('class="irow-side"', false)
            ->assertSee($deal->reference);
    }

    public function test_hero_buttons_wrap_inside_the_480px_breakpoint(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        $phone = substr($css, strpos($css, '@media (max-width:480px){'));
        $this->assertStringContainsString('.hero-cta{flex-wrap:wrap}', $phone);

        // The buttons themselves are unchanged — only the row wraps.
        $this->get('/')->assertOk()
            ->assertSee('class="row gap10 hero-cta"', false)
            ->assertSee('Find creators')
            ->assertSee('Post a campaign');
    }

    // -- helpers (mirroring ClippingListPagesTest) ------------------------

    private function postClippingCampaign($brand): void
    {
        // The live demo row's values: the title that collided with the
        // rate at 390px, at the same rate and budget.
        $this->actingAs($brand)->post('/clipping/campaigns', [
            'title' => 'DEMO Clipping Campaign — QA',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 25,
            'budget' => 600,
            'video_url' => 'https://example.com/video.mp4',
        ])->assertRedirect();
    }

    /** A clipping deal that has been hired, funded and posted. */
    private function postedClippingDeal(): array
    {
        $brand = $this->makeUser('Brand', 'brand2@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);
        $this->postClippingCampaign($brand);
        $campaign = \App\Models\Campaign::where('title', 'DEMO Clipping Campaign — QA')->firstOrFail();

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        // The clipping hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $deal = \App\Models\Deal::where('source', 'clipping')->firstOrFail();
        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();
        // The post-link route sits behind the first-deal gate too.
        $this->answerSource($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])->assertRedirect();

        return [$brand, $creator, $deal->fresh()];
    }
}
