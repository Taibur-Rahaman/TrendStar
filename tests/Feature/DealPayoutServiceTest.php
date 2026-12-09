<?php

namespace Tests\Feature;

use App\Domain\Payments\DealPayoutService;
use App\Enums\PayoutMethod;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DealPayoutServiceTest extends TestCase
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

    public function test_new_deal_defaults_to_escrow_with_guarantee(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator);

        // In-memory defaults: DB column defaults do not appear on a fresh model.
        $this->assertSame(PayoutMethod::Escrow, $deal->payoutMethod());
        $this->assertTrue($deal->guaranteeApplies());
        $this->assertTrue($deal->guarantee_applies);

        $service = new DealPayoutService;
        $service->selectMethod($deal, PayoutMethod::Escrow, 'escrow_hold');

        $this->assertTrue($deal->fresh()->guarantee_applies);
    }

    public function test_p2p_drops_the_guarantee(): void
    {
        [$brand, $creator] = $this->users();
        $deal = (new DealPayoutService)->selectMethod($this->deal($brand, $creator), PayoutMethod::P2p, 'wise', ['account_reference' => 'WISE-1']);

        $this->assertSame('p2p', $deal->payout_method);
        $this->assertFalse($deal->guaranteeApplies());
        $this->assertFalse($deal->guarantee_applies);
    }

    public function test_crypto_drops_the_guarantee(): void
    {
        [$brand, $creator] = $this->users();
        $deal = (new DealPayoutService)->selectMethod($this->deal($brand, $creator), PayoutMethod::Crypto, 'crypto_p2p', ['wallet_address' => '0xabc', 'network' => 'TRC20']);

        $this->assertSame('crypto', $deal->payout_method);
        $this->assertFalse($deal->guaranteeApplies());
    }

    public function test_direct_bank_drops_the_guarantee(): void
    {
        [$brand, $creator] = $this->users();
        $deal = (new DealPayoutService)->selectMethod($this->deal($brand, $creator), PayoutMethod::DirectBank, 'swift', ['account_reference' => 'SWIFT-1']);

        $this->assertSame('direct_bank', $deal->payout_method);
        $this->assertFalse($deal->guaranteeApplies());
    }

    public function test_crypto_requires_a_wallet_address(): void
    {
        [$brand, $creator] = $this->users();

        $this->expectException(InvalidArgumentException::class);
        (new DealPayoutService)->selectMethod($this->deal($brand, $creator), PayoutMethod::Crypto, 'crypto_p2p', []);
    }

    public function test_creator_confirms_receipt_on_non_escrow_and_method_then_locks(): void
    {
        [$brand, $creator] = $this->users();
        $service = new DealPayoutService;
        $deal = $service->selectMethod($this->deal($brand, $creator), PayoutMethod::P2p, 'wise', ['account_reference' => 'WISE-1']);

        // Security fix H2: receipt confirmation needs a closable state —
        // a fresh deal has done no work yet, so the fixture moves it to
        // in_hold (work progressed, no escrow hold, no payouts) first.
        $deal->forceFill(['status' => 'in_hold'])->save();

        $closed = $service->confirmReceipt($deal, $creator);

        $this->assertSame('paid_out', $closed->status);
        $this->assertNotNull($closed->paid_out_at);
        $this->assertSame($creator->id, (int) $closed->payout_confirmed_by);

        $this->expectException(RuntimeException::class);
        $service->selectMethod($closed, PayoutMethod::Escrow, 'escrow_hold');
    }

    public function test_only_the_creator_can_confirm_receipt(): void
    {
        [$brand, $creator] = $this->users();
        $service = new DealPayoutService;
        $deal = $service->selectMethod($this->deal($brand, $creator), PayoutMethod::P2p, 'wise');

        $this->expectException(InvalidArgumentException::class);
        $service->confirmReceipt($deal, $brand);
    }

    public function test_escrow_cannot_close_by_receipt_confirmation(): void
    {
        [$brand, $creator] = $this->users();
        $service = new DealPayoutService;
        $deal = $service->selectMethod($this->deal($brand, $creator), PayoutMethod::Escrow, 'escrow_hold');

        $this->expectException(RuntimeException::class);
        $service->confirmReceipt($deal, $creator);
    }

    public function test_invalid_channel_is_rejected(): void
    {
        [$brand, $creator] = $this->users();

        $this->expectException(InvalidArgumentException::class);
        (new DealPayoutService)->selectMethod($this->deal($brand, $creator), PayoutMethod::Escrow, 'wise');
    }
}
