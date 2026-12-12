<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealPayoutMethodTest extends TestCase
{
    use RefreshDatabase;

    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }

    private function deal(User $brand, User $creator): Deal
    {
        return Deal::create(['reference' => 'TS-20418', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id, 'title' => 'Reel', 'amount_minor' => 1_000_000]);
    }

    private function assertNoBengaliOrEmoji(string $content): void
    {
        // Dashboard UI redesign (owner, 2026-12-09): the top-bar language
        // pill is the one sanctioned place for Bengali script — it reads
        // "EN / বাংলা" and links to Settings > Language. Strip it before
        // asserting the rest of the page is English-only.
        $content = preg_replace('/<a class="lang-pill".*?<\/a>/s', '', $content) ?? $content;
        $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', $content, 'Page contains Bengali text.');
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $content, 'Page contains emoji.');
        $this->assertStringNotContainsString('৳', $content);
    }

    public function test_guarantee_badge_appears_only_on_escrow(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);

        $content = $this->actingAs($brand)->get(route('deals.payout', $deal))->assertOk()->getContent();

        $this->assertSame(1, substr_count($content, 'Guarantee applies'));
        $this->assertStringContainsString('No guarantee', $content);
        $this->assertStringContainsString('Crypto P2P is a grey zone', $content);
    }

    public function test_brand_can_switch_the_deal_to_p2p(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);

        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), [
            'payout_method' => 'p2p', 'payout_channel' => 'wise',
            'account_reference' => 'WISE-1', 'risk_acknowledged' => '1',
        ])->assertRedirect(route('deals.payout', $deal));

        $fresh = $deal->fresh();
        $this->assertSame('p2p', $fresh->payout_method);
        $this->assertSame('wise', $fresh->payout_channel);
        $this->assertFalse((bool) $fresh->guarantee_applies);
    }

    public function test_crypto_requires_a_wallet_address_on_the_form(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);

        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), [
            'payout_method' => 'crypto', 'payout_channel' => 'crypto_p2p', 'risk_acknowledged' => '1',
        ])->assertSessionHasErrors('payout_method');

        $this->assertSame('escrow', $deal->fresh()->payout_method);
    }

    public function test_creator_confirms_receipt_to_close_a_p2p_deal(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);
        $deal->forceFill(['payout_method' => 'p2p', 'payout_channel' => 'wise', 'guarantee_applies' => false])->save();

        // Security fix H2: receipt confirmation needs a closable state —
        // the fixture moves the deal to in_hold (work progressed) first.
        $deal->forceFill(['status' => 'in_hold'])->save();

        // The receipt-confirm route sits behind the deal-close gate.
        $this->answerSource($creator, 'deal_close');

        $this->actingAs($creator)->post(route('deals.payout.confirm', $deal))->assertRedirect(route('deals.payout', $deal));

        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    public function test_strangers_cannot_open_the_payout_page(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);
        $stranger = User::create(['name' => 'Stranger', 'email' => 's@example.com', 'password' => 'secret123A']);

        // Guest first: actingAs() persists for later requests in the same test.
        $this->get(route('deals.payout', $deal))->assertRedirect('/login');
        $this->actingAs($stranger)->get(route('deals.payout', $deal))->assertForbidden();
    }

    public function test_payout_page_has_no_bengali_or_emoji(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);

        $content = $this->actingAs($brand)->get(route('deals.payout', $deal))->assertOk()->getContent();

        $this->assertNoBengaliOrEmoji($content);
        // Money is rendered with the ISO code, never the ৳ symbol.
        $this->assertStringContainsString('BDT 10,000', $content);
    }
}
