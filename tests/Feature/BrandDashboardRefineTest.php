<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\BrandProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Brand dashboard refine (owner's reference image, 2026-12-10): the four
 * "Right now" figures as stat cards in a row, a two-column layout (main
 * lists + quick actions | credit-card wallet, wallet breakdown, platform
 * rules, Invite & Earn), and the profile banner above the stats while the
 * profile is missing. Same real data as before — only the layout moved.
 * The creator dashboard mirrors the same two-column pattern.
 */
class BrandDashboardRefineTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    /** Assert one stat card shows the given value on the dashboard. */
    private function assertStatCard(string $html, string $label, string $value): void
    {
        $pattern = '/'.preg_quote($label, '/').'<\/span>.*?<span class="v num">'.preg_quote($value, '/').'<\/span>/s';
        $this->assertMatchesRegularExpression($pattern, $html);
    }

    public function test_brand_dashboard_shows_four_stat_cards_with_real_figures(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $campaign = $this->makeCampaign($brand, ['title' => 'Open Campaign']);
        $this->applyTo($creator, $campaign);
        $this->fundedDeal($brand, $creator);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('class="stat-row"', $html);
        // Two open campaigns (the explicit one + the funded deal's).
        $this->assertStatCard($html, 'Live campaigns', '2');
        $this->assertStatCard($html, 'Applications to review', '1');
        $this->assertStatCard($html, 'Deals awaiting draft', '1');
        // fundedDeal(10,000 BDT) funds the deal into escrow.
        $this->assertStatCard($html, 'In escrow', 'BDT 10,000');
        // The old tall "Right now" rows card is gone (rn-row), but the
        // stat strip now carries a "Right now" section heading — the
        // heading itself is asserted in EyeToggleScopeTest.
        $this->assertStringNotContainsString('rn-row', $html);
    }

    public function test_brand_dashboard_shows_black_wallet_card_with_real_balances(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();

        // Credit-card-style wallet, kept prominent on the right column.
        $this->assertStringContainsString('class="wallet-card"', $html);
        $this->assertStringContainsString('TrendStar Wallet', $html);
        $this->assertStringContainsString('>BRAND<', $html);
        $this->assertStringContainsString('Available balance', $html);
        $this->assertStringContainsString('Escrow <span data-bal-amt>BDT 10,000</span>', $html);
        $this->assertStringContainsString('href="'.route('wallet.index').'"', $html);

        // Wallet breakdown below it, same real totals as before.
        $this->assertStringContainsString('Ready to pay out', $html);
        $this->assertStringContainsString('In 7-day hold', $html);
        $this->assertStringContainsString('Paid out', $html);
        $this->assertStringContainsString('Held in escrow', $html);
        $this->assertStringContainsString('BDT 10,000', $html);
        $this->assertStringNotContainsString('wallet-strip', $html);
    }

    public function test_brand_dashboard_rules_card_shows_real_platform_values(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('Platform fee for brands', false)
            ->assertSee('0%', false)
            ->assertSee('Draft review window', false)
            ->assertSee('72h', false)
            ->assertSee('Unflagged drafts auto-approve after 72h.', false);
    }

    public function test_brand_dashboard_shows_setup_banner_only_when_profile_is_missing(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('class="setup-banner"', $html);
        $this->assertStringContainsString('Set up your brand profile', $html);
        $this->assertStringContainsString('Create brand profile', $html);
        $this->assertStringNotContainsString('id="profile-card"', $html);

        $profile = new BrandProfile(['company_name' => 'Acme Ltd', 'category' => 'beauty']);
        $profile->user()->associate($brand);
        $profile->save();

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="setup-banner"', $html);
        $this->assertStringNotContainsString('Set up your brand profile', $html);
        $this->assertStringContainsString('id="profile-card"', $html);
        $this->assertStringContainsString('Acme Ltd', $html);
    }

    public function test_creator_dashboard_mirrors_the_two_column_layout(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $waiting = $this->makeCampaign($brand, ['title' => 'Waiting Campaign']);
        $this->applyTo($creator, $waiting);
        $this->fundedDeal($brand, $creator);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        // Same two-column skeleton as the brand dashboard.
        $this->assertStringContainsString('class="dash-cols"', $html);
        $this->assertStringContainsString('class="dash-main"', $html);
        $this->assertStringContainsString('class="dash-side"', $html);
        $this->assertStringContainsString('class="stat-row"', $html);

        $this->assertStatCard($html, 'Applications waiting', '1');
        $this->assertStatCard($html, 'Deals in progress', '1');
        $this->assertStatCard($html, 'Drafts to send', '1');
        $this->assertStatCard($html, 'Payout in hold', 'BDT 0');

        // Black wallet card with the CREATOR badge, same real totals.
        $this->assertStringContainsString('class="wallet-card"', $html);
        $this->assertStringContainsString('>CREATOR<', $html);
        $this->assertStringContainsString('Available balance', $html);

        // Creator rules card: fee, payout hold, cashback note.
        $this->assertStringContainsString('TrendStar fee', $html);
        $this->assertStringContainsString('30%', $html);
        $this->assertStringContainsString('Payout hold', $html);
        $this->assertStringContainsString('7 days', $html);
        $this->assertStringContainsString('10% back from your 2nd deal each month.', $html);

        // Main column: applications list + quick actions; no profile yet,
        // so the banner carries the call to action.
        $this->assertStringContainsString('Your applications', $html);
        $this->assertStringContainsString('Waiting Campaign', $html);
        $this->assertStringContainsString('Quick actions', $html);
        $this->assertStringContainsString('class="setup-banner"', $html);
        $this->assertStringContainsString('Create your creator profile', $html);
    }

    public function test_dashboard_columns_and_stat_row_stack_on_phones(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // Desktop: two balanced columns, four stat cards in a row.
        $this->assertStringContainsString('.dash-cols{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(0,1fr)', $css);
        $this->assertStringContainsString('.stat-row{display:grid;grid-template-columns:repeat(4,1fr)', $css);
        // Phones: columns stack, stat cards go 2-up.
        $phone = substr($css, strpos($css, '@media (max-width:720px){'));
        $this->assertStringContainsString('.dash-cols{grid-template-columns:1fr}', $phone);
        $this->assertStringContainsString('.stat-row{grid-template-columns:1fr 1fr}', $phone);
        // The old full-width grid is gone.
        $this->assertStringNotContainsString('.dash-grid', $css);
    }
}
