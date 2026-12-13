<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Dashboard-wallet audit fixes (page audit, Batch 2 creator + Batch 3
 * brand, 2026-12-10): all five audited items are stale-CSS symptoms.
 * Re-derived from the code at HEAD 0d2b3646:
 * - exactly ONE wallet-card anchor exists in dashboard.blade.php, so
 *   there is no duplicate wallet markup to remove (brand item 2's
 *   "stray duplicate strip" is the same single card rendered unstyled);
 * - the stylesheet already defines .wallet-card, .wc-rows/.wc-row,
 *   .qa-grid/.qa-tile, .k4, .stat-row and .dash-cols, so the unstyled
 *   strip, the single-column wallet stats, the stacked /wallet cards
 *   and the run-together quick actions all heal with the css-version-bump
 *   patch (?v=1 → ?v=2) — no wallet markup, money logic or copy is
 *   touched here;
 * - brand item 4 (wallet card ~60% empty on the right) has no code-level
 *   cause at HEAD: the card is display:block across the full right
 *   column and its header/footer rows are space-between, so nothing in
 *   the markup produces an empty right side. No tweak is included for
 *   it — it can only be judged live after the ?v=2 deploy.
 *
 * These tests therefore PIN the wallet markup and classes the ?v=2
 * stylesheet styles, so a future regression is caught. All figures come
 * from real records — nothing here invents a number. The 72h vs 48h
 * draft-review copy contradiction was resolved by WS-5C §5.7 (both
 * windows 72h) and is deliberately not asserted here.
 */
class DashboardWalletTest extends TestCase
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

    public function test_creator_dashboard_has_exactly_one_wallet_card(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        $html = $this->dashboardHtml($creator);

        // The dashboard loads the stylesheet whose rules style the card.
        $this->assertStringContainsString('css/trendstar.css', $html);

        // One wallet card only — a second "TrendStar Wallet" summary would
        // be the stray duplicate strip the audit saw (brand item 2).
        $this->assertSame(1, substr_count($html, 'class="wallet-card"'));
        $this->assertSame(1, substr_count($html, 'TrendStar Wallet'));
        $this->assertStringNotContainsString('wallet-strip', $html);

        // Credit-card wallet, CREATOR badge, real totals: nothing is
        // ready yet, escrow is the brand's, so both read BDT 0.
        $this->assertStringContainsString('>CREATOR<', $html);
        $this->assertStringContainsString('Available balance', $html);
        $this->assertStringContainsString('Escrow <span data-bal-amt>BDT 0</span>', $html);
        $this->assertStringContainsString('href="'.route('wallet.index').'"', $html);
    }

    public function test_brand_dashboard_has_exactly_one_wallet_card(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        // fundedDeal(10,000 BDT) funds the deal into escrow.
        $this->fundedDeal($brand, $creator);

        $html = $this->dashboardHtml($brand);

        // One wallet card only — no stray duplicate summary between the
        // quick actions and the card (brand item 2).
        $this->assertSame(1, substr_count($html, 'class="wallet-card"'));
        $this->assertSame(1, substr_count($html, 'TrendStar Wallet'));
        $this->assertStringNotContainsString('wallet-strip', $html);

        $this->assertStringContainsString('>BRAND<', $html);
        $this->assertStringContainsString('Available balance', $html);
        $this->assertStringContainsString('Escrow <span data-bal-amt>BDT 10,000</span>', $html);
        $this->assertStringContainsString('href="'.route('wallet.index').'"', $html);
    }

    public function test_dashboard_wallet_breakdown_is_four_structured_rows(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        // Brand: the four breakdown rows, in order, each with its label
        // and its value in separate elements (creator item 3 — not a
        // plain single-column list of small text lines). Scoped to the
        // "Wallet" breakdown section: the platform-rules card below it
        // reuses .wc-row for its own two rows.
        $html = $this->dashboardHtml($brand);
        $section = $this->walletBreakdownSection($html);
        $this->assertSame(4, substr_count($section, 'class="wc-row"'));
        $this->assertOrdered($section, [
            '<div class="wc-row"><span>Ready to pay out</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>In 7-day hold</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>Paid out</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>Held in escrow</span> <span class="num" data-bal-amt>BDT 10,000</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
        ]);
        $this->assertStringContainsString('View wallet', $html);

        // Creator: same four-row structure (all BDT 0 — nothing is ready,
        // nothing is held for the creator yet, escrow is the brand's).
        $section = $this->walletBreakdownSection($this->dashboardHtml($creator));
        $this->assertSame(4, substr_count($section, 'class="wc-row"'));
        $this->assertOrdered($section, [
            '<div class="wc-row"><span>Ready to pay out</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>In 7-day hold</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>Paid out</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
            '<div class="wc-row"><span>Held in escrow</span> <span class="num" data-bal-amt>BDT 0</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>',
        ]);
    }

    /** The "Wallet" breakdown section of a dashboard page. */
    private function walletBreakdownSection(string $html): string
    {
        $start = strpos($html, '<h3>Wallet</h3>');
        $this->assertNotFalse($start, 'The dashboard must have a Wallet breakdown section.');
        $end = strpos($html, '</section>', $start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    public function test_dashboard_stat_cards_are_four_label_value_cards(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $campaign = $this->makeCampaign($brand, ['title' => 'Open Campaign']);
        $this->applyTo($creator, $campaign);
        $this->fundedDeal($brand, $creator);

        // Four stat cards per dashboard, each a link whose label and
        // value are separate spans — so they cannot run together
        // ("AvailableBDT 0") once the stylesheet applies.
        foreach ([$brand, $creator] as $user) {
            $html = $this->dashboardHtml($user);
            $this->assertSame(4, substr_count($html, 'class="stat-card glass"'));
            $this->assertMatchesRegularExpression(
                '/<a class="stat-card glass" href="[^"]+">\s*<span class="lbl">[^<]+<\/span>\s*<span class="v num">[^<]+<\/span>\s*<\/a>/',
                $html
            );
        }
    }

    public function test_dashboard_quick_actions_are_spaced_tiles(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        // Brand: 7 tiles; creator: 6 tiles. Each tile is an icon span
        // plus its label text (brand item 3 — labels run together only
        // when the .qa-grid/.qa-tile rules are missing).
        $html = $this->dashboardHtml($brand);
        $this->assertStringContainsString('class="qa-grid"', $html);
        $this->assertSame(7, substr_count($html, 'class="qa-tile"'));
        $this->assertOrdered($html, [
            'Post campaign', 'Clipping campaign', 'Find creators',
            'Messages', 'Wallet', 'Invite &amp; Earn', 'Marketplace',
        ]);
        $this->assertMatchesRegularExpression(
            '/<a class="qa-tile" href="[^"]+"><span class="rn-ic [a-z]+"><svg/s',
            $html
        );

        $html = $this->dashboardHtml($creator);
        $this->assertSame(6, substr_count($html, 'class="qa-tile"'));
        $this->assertOrdered($html, [
            'Find campaigns', 'My profile',
            'Messages', 'Wallet', 'Invite &amp; Earn', 'Marketplace',
        ]);
    }

    public function test_wallet_card_structure_balances_header_and_footer(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        // Structural pin for brand item 4 (wallet card ~60% empty on the
        // right): the card's header row carries the title and the badge
        // at opposite ends, the label and the amount are separate block
        // spans, and the footer row carries the name and the escrow at
        // opposite ends. Whether that reads as balanced on screen still
        // needs a live check after the ?v=2 deploy — this test only pins
        // the structure so a markup change cannot silently break it.
        $card = $this->walletCard($this->dashboardHtml($brand));
        $this->assertOrdered($card, [
            '<span class="wc-top"><span>TrendStar Wallet</span> <span class="wc-badge">BRAND</span></span>',
            '<span class="wc-chip"',
            '<span class="wc-lbl">Available balance</span>',
            '<span class="wc-amount num" data-bal-amt>BDT 0</span>',
            '<span class="wc-foot"><span>Brand</span> <span>Escrow <span data-bal-amt>BDT 10,000</span><span data-bal-mask aria-hidden="true">••••••</span></span></span>',
        ]);
    }

    public function test_wallet_page_stat_cards_use_four_across_grid(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->fundedDeal($brand, $creator);

        // /wallet: one .k4 grid holding exactly four stat cards (Batch 2
        // /wallet item — they stack in one column only when the .k4 rule
        // is missing). Brand sees its escrow total in the grid.
        $html = $this->actingAs($brand)->get('/wallet')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="k4"'));
        $this->assertSame(4, substr_count($html, 'class="glass kpi"'));
        $this->assertOrdered($html, [
            'In 7-day hold', 'Ready to pay out', 'Paid out', 'Held in escrow (as brand)',
        ]);
        $this->assertStringContainsString('BDT 10,000', $html);

        // Creator: same grid, same four cards.
        $html = $this->actingAs($creator)->get('/wallet')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="k4"'));
        $this->assertSame(4, substr_count($html, 'class="glass kpi"'));
    }

    public function test_dashboard_wallet_css_rules_exist(): void
    {
        $css = file_get_contents(public_path('css/trendstar.css'));

        // The wallet card spans its column; header and footer rows push
        // their ends apart, so the card fills its width.
        $this->assertStringContainsString('.wallet-card{display:block;background:#101014;color:#fff;border-radius:20px;padding:20px 22px 18px;box-shadow:var(--sh);text-decoration:none}', $css);
        $this->assertStringContainsString('.wc-top{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:15px;font-weight:650}', $css);
        $this->assertStringContainsString('.wc-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px;font-size:13px;color:rgba(255,255,255,.75)}', $css);
        // Breakdown rows are flex rows with label left, value right.
        $this->assertStringContainsString('.wc-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid var(--line);font-size:13.5px}', $css);
        // Quick actions are a 3-column grid of spaced tiles.
        $this->assertStringContainsString('.qa-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:14px}', $css);
        $this->assertStringContainsString('.qa-tile{display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px 8px 13px;border-radius:14px;background:rgba(15,15,20,.035);text-align:center;font-size:12.5px;font-weight:600;color:var(--ink2)}', $css);
        // /wallet stat cards are a 4-across grid on desktop. The only
        // other .k4 rule is the phone one (max-width 720px, 2-up) — no
        // rule ever stacks them in one full-width column.
        $this->assertStringContainsString('.k4{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}', $css);
        $this->assertSame(2, substr_count($css, '.k4{'));
        $this->assertStringContainsString('.k4{grid-template-columns:1fr 1fr;gap:12px}', $css);
        $this->assertLessThan(
            strpos($css, '.k4{grid-template-columns:1fr 1fr;gap:12px}'),
            strpos($css, '@media (max-width:720px){')
        );
    }
}
