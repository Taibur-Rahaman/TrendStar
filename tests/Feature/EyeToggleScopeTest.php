<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Eye-toggle scope + "Right now" heading (live re-verification, 2026-12-13):
 * clicking the top-bar eye hid only the top-bar balance pill — the
 * dashboard wallet card, the wallet breakdown and the /wallet KPI cards
 * kept showing their amounts. The toggle now also adds .bal-hidden to
 * <body>, and every balance amount on the page carries a
 * [data-bal-amt] / [data-bal-mask] pair styled by body.bal-hidden rules.
 * Individual transaction amounts (payout / escrow rows on /wallet) are
 * NOT balance amounts and stay visible by design.
 * The dashboard stat strip also carries its "Right now" section heading
 * (the four figures were rendered with no heading).
 *
 * Feature tests cannot click JS: the on/off click itself is proven by
 * the JS-source + CSS pairing, not by a browser click — a live check
 * after deploy should click the eye twice and confirm.
 */
class EyeToggleScopeTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    /** A funded 10,000 BDT deal, so every balance figure is real. */
    private function fundedPair(): array
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->fundedDeal($brand, $creator);

        return [$brand, $creator];
    }

    private function dashboardHtml(User $user): string
    {
        return $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
    }

    public function test_brand_dashboard_shows_right_now_heading_above_stat_strip(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->dashboardHtml($brand);

        $this->assertMatchesRegularExpression('/<h3>Right now<\/h3>.*class="stat-row"/s', $html);
    }

    public function test_creator_dashboard_shows_right_now_heading_above_stat_strip(): void
    {
        [, $creator] = $this->fundedPair();
        $html = $this->dashboardHtml($creator);

        $this->assertMatchesRegularExpression('/<h3>Right now<\/h3>.*class="stat-row"/s', $html);
    }

    public function test_brand_dashboard_balance_amounts_are_all_maskable(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->dashboardHtml($brand);

        // Wallet card (1) + escrow in the card footer (1) + breakdown (4).
        $this->assertSame(6, substr_count($html, 'data-bal-amt'));
        $this->assertSame(6, substr_count($html, 'data-bal-mask'));
        // The wallet-card amount is marked, with its own mask sibling.
        $this->assertMatchesRegularExpression('/<span class="wc-amount num" data-bal-amt>[^<]+<\/span><span class="wc-amount num" data-bal-mask aria-hidden="true">••••••<\/span>/', $html);
        // The footer escrow amount is marked too (funded 10,000 BDT deal).
        $this->assertStringContainsString('<span data-bal-amt>BDT 10,000</span><span data-bal-mask aria-hidden="true">••••••</span>', $html);
    }

    public function test_creator_dashboard_balance_amounts_are_all_maskable(): void
    {
        [, $creator] = $this->fundedPair();
        $html = $this->dashboardHtml($creator);

        $this->assertSame(6, substr_count($html, 'data-bal-amt'));
        $this->assertSame(6, substr_count($html, 'data-bal-mask'));
        $this->assertMatchesRegularExpression('/<span class="wc-amount num" data-bal-amt>[^<]+<\/span><span class="wc-amount num" data-bal-mask aria-hidden="true">••••••<\/span>/', $html);
    }

    public function test_wallet_page_kpi_amounts_are_maskable(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->actingAs($brand)->get(route('wallet.index'))->assertOk()->getContent();

        $this->assertSame(4, substr_count($html, 'data-bal-amt'));
        $this->assertSame(4, substr_count($html, 'data-bal-mask'));
        // The brand's escrow KPI carries the real funded figure.
        $this->assertStringContainsString('<div class="v num" data-bal-amt>BDT 10,000</div><div class="v num" data-bal-mask aria-hidden="true">••••••</div>', $html);
    }

    public function test_wallet_page_transaction_amounts_stay_visible(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->actingAs($brand)->get(route('wallet.index'))->assertOk()->getContent();

        // The funded deal leaves an escrow row for the brand; its amount
        // is a transaction amount, not a balance amount — no marker, and
        // still shown in plain text.
        $this->assertStringContainsString('Escrow on your deals', $html);
        $this->assertStringContainsString('<span class="b num">BDT 10,000</span>', $html);
        $this->assertSame(4, substr_count($html, 'data-bal-amt'));
    }

    public function test_top_bar_balance_card_still_wired(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->dashboardHtml($brand);

        $this->assertStringContainsString('<div class="bal-card" data-bal>', $html);
        $this->assertStringContainsString('data-bal-eye', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
        $this->assertStringContainsString('class="bal-amt num"', $html);
        $this->assertStringContainsString('class="bal-mask num"', $html);
    }

    public function test_toggle_script_toggles_body_hidden_class(): void
    {
        [$brand] = $this->fundedPair();
        $html = $this->dashboardHtml($brand);

        $this->assertStringContainsString("card.classList.toggle('bal-hidden')", $html);
        $this->assertStringContainsString("document.body.classList.toggle('bal-hidden', hidden)", $html);
    }

    public function test_css_contains_body_hidden_balance_rules(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        $this->assertStringContainsString('[data-bal-mask]{display:none}', $css);
        // Baseline fix (2026-12-13): without this (0,2,0) rule the
        // wallet-card balance mask — which also carries .wc-amount, set
        // display:block later in the file — showed as a dots row at
        // baseline. The (0,3,0) hidden-state rule below still wins on click.
        $this->assertStringContainsString('.wc-amount[data-bal-mask]{display:none}', $css);
        $this->assertStringContainsString('body.bal-hidden [data-bal-amt]{display:none}', $css);
        $this->assertStringContainsString('body.bal-hidden [data-bal-mask]{display:inline}', $css);
        $this->assertStringContainsString('body.bal-hidden .wc-amount[data-bal-mask]{display:block}', $css);
        $this->assertStringContainsString('body.bal-hidden .kpi .v[data-bal-mask]{display:block}', $css);
    }
}
