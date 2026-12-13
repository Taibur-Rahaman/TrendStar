<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Dashboard-cosmetic audit fixes (live checks, 2026-12-11 02:45 +06,
 * 1920px viewport, live HEAD 8e8f37e2). Root causes, re-derived from
 * the code at 8e8f37e2:
 *
 * Item 1 — "Platform rules" heading missing on creator /dashboard:
 * the string "Platform rules" did not exist anywhere in app/ or
 * resources/. The platform-figures section in dashboard.blade.php
 * (the third .dash-side section, shared by both modes) rendered its
 * rows with no heading at all — the brand-dashboard-refine patch's
 * comment promises "the platform rules" in the right column, but no
 * <h3> was ever added. Fix: a "Platform rules" heading on that
 * section, reusing the .sec-title pattern of the Wallet section
 * above it. No rule text is invented and no value is changed.
 *
 * Item 2 — brand dashboard black Wallet card ~60% empty on the
 * right: the card's middle band was a left-aligned vertical stack
 * (.wc-chip, .wc-lbl, .wc-amount, all display:block), so the right
 * ~60% of the band was empty black space while the top (.wc-top)
 * and bottom (.wc-foot) rows already span the card via
 * space-between. Fix: the chip and the balance now share one flex
 * row (.wc-mid — chip left, balance right-aligned), so the band
 * spans the card. Same real figures, no new data, no invented
 * numbers.
 *
 * WS-5C §5.7 resolved the 72h vs 48h draft-review copy contradiction
 * (PM decision: both windows are 72h) — both values are pinned here
 * as 72h.
 */
class DashboardCosmeticTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function dashboardHtml(User $user): string
    {
        return $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
    }

    /** The wallet card anchor, as a substring, from a dashboard page. */
    private function walletCard(string $html): string
    {
        $this->assertMatchesRegularExpression(
            '/<a class="wallet-card"[^>]*>(.*?)<\/a>/s',
            $html,
            'The dashboard must render exactly one wallet card.'
        );
        preg_match('/<a class="wallet-card"[^>]*>(.*?)<\/a>/s', $html, $m);

        return $m[0];
    }

    /** Assert each of the given labels appears after the previous one. */
    private function assertOrdered(string $html, array $labels): void
    {
        $pos = -1;
        foreach ($labels as $label) {
            $next = strpos($html, $label, $pos + 1);
            $this->assertNotFalse($next, "Expected '{$label}' after position {$pos}.");
            $this->assertGreaterThan($pos, $next);
            $pos = $next;
        }
    }

    public function test_creator_dashboard_shows_platform_rules_heading(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        $html = $this->dashboardHtml($creator);

        // Exactly one heading, on the rules section — after the Wallet
        // breakdown section, before the creator rules rows.
        $this->assertSame(1, substr_count($html, '<h3>Platform rules</h3>'));
        $this->assertGreaterThan(
            strpos($html, '<h3>Wallet</h3>'),
            strpos($html, '<h3>Platform rules</h3>'),
            'The Platform rules heading must sit on the rules section, after the Wallet breakdown.'
        );
        $this->assertOrdered($html, [
            '<h3>Platform rules</h3>',
            'TrendStar fee',
            'Payout hold',
        ]);

        // Values unchanged: fee 30%, hold 7 days, cashback line intact.
        $this->assertStringContainsString('30%', $html);
        $this->assertStringContainsString('7 days', $html);
        $this->assertStringContainsString('10% back from your 2nd deal each month.', $html);
    }

    public function test_brand_dashboard_shows_platform_rules_heading(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        $html = $this->dashboardHtml($brand);

        $this->assertSame(1, substr_count($html, '<h3>Platform rules</h3>'));
        $this->assertGreaterThan(
            strpos($html, '<h3>Wallet</h3>'),
            strpos($html, '<h3>Platform rules</h3>'),
            'The Platform rules heading must sit on the rules section, after the Wallet breakdown.'
        );
        $this->assertOrdered($html, [
            '<h3>Platform rules</h3>',
            'Draft review window',
            'Unflagged drafts auto-approve after 72h.',
        ]);

        // WS-5C §5.7: review window and auto-approve are both 72h now —
        // the old 48h auto-approve contradicted the 72h review window.
        $this->assertStringContainsString('72h', $html);
        $this->assertStringNotContainsString('48h', $html);
        $this->assertStringContainsString('Platform fee for brands', $html);
    }

    public function test_wallet_card_middle_band_spans_the_card(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        // Brand: chip and balance share one flex row — chip first,
        // then the balance block holding the label and the amount.
        // The old left-aligned stack (chip, label, amount as bare
        // siblings) is gone.
        $card = $this->walletCard($this->dashboardHtml($brand));
        $this->assertOrdered($card, [
            '<span class="wc-top"><span>TrendStar Wallet</span> <span class="wc-badge">BRAND</span></span>',
            '<span class="wc-mid">',
            '<span class="wc-chip"',
            '<span class="wc-balance">',
            '<span class="wc-lbl">Available balance</span>',
            '<span class="wc-amount num" data-bal-amt>BDT 0</span>',
            '<span class="wc-foot"><span>Brand</span> <span>Escrow <span data-bal-amt>BDT 10,000</span><span data-bal-mask aria-hidden="true">••••••</span></span></span>',
        ]);

        // Creator: same structure, CREATOR badge, both totals BDT 0.
        $card = $this->walletCard($this->dashboardHtml($creator));
        $this->assertOrdered($card, [
            '<span class="wc-top"><span>TrendStar Wallet</span> <span class="wc-badge">CREATOR</span></span>',
            '<span class="wc-mid">',
            '<span class="wc-chip"',
            '<span class="wc-balance">',
            '<span class="wc-lbl">Available balance</span>',
            '<span class="wc-amount num" data-bal-amt>BDT 0</span>',
            '<span class="wc-foot"><span>Creator</span> <span>Escrow <span data-bal-amt>BDT 0</span><span data-bal-mask aria-hidden="true">••••••</span></span></span>',
        ]);
    }

    public function test_wallet_card_mid_band_css_rules_exist(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // New rules: the middle band is a flex row spanning the card
        // (chip left, balance right-aligned); the chip's own margins
        // are zeroed inside the row, which carries the spacing.
        $this->assertStringContainsString('.wc-mid{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin:18px 0 14px}', $css);
        $this->assertStringContainsString('.wc-mid .wc-chip{margin:0}', $css);
        $this->assertStringContainsString('.wc-balance{display:block;text-align:right}', $css);

        // Pre-existing rules untouched: the chip keeps its size and
        // gold gradient, the top/foot rows still span the card.
        $this->assertStringContainsString('.wc-chip{display:block;width:46px;height:32px;border-radius:7px;background:linear-gradient(135deg,#F7CE68,#E8A93B);margin:18px 0 14px}', $css);
        $this->assertStringContainsString('.wc-top{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:15px;font-weight:650}', $css);
        $this->assertStringContainsString('.wc-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px;font-size:13px;color:rgba(255,255,255,.75)}', $css);
    }
}
