<?php

namespace Tests\Feature;

use App\Domain\Payments\EscrowService;
use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function approvedPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);

        // The payout-confirm routes sit behind the deal-close gate.
        $this->answerSource($creator, 'deal_close');

        return [$brand, $creator, $deal];
    }

    public function test_payout_page_shows_seven_day_hold_countdown(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($creator)->get("/deals/{$deal->id}/payout")->assertOk()->assertSee('7 days left');
    }

    public function test_payout_cannot_be_confirmed_during_the_hold(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $payout = $deal->payouts()->first();

        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();
        $this->assertSame('queued', $payout->fresh()->status);
        $this->assertNotSame('paid_out', $deal->fresh()->status);
    }

    public function test_release_command_flips_expired_holds_to_ready(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $this->travelTo(now()->addDays(8));

        $this->artisan('trendstar:release-payouts')->assertOk();

        $this->assertSame('ready', $deal->payouts()->first()->fresh()->status);
        $this->assertSame('released', $deal->escrowHolds()->first()->fresh()->status);
    }

    public function test_creator_confirms_receipt_and_deal_is_paid_out(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        app(EscrowService::class)->releaseDue();
        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();
        $payout = $deal->payouts()->first();

        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();

        $this->assertSame('paid_out', $payout->fresh()->status);
        $this->assertSame('paid_out', $deal->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', ['user_id' => $creator->id, 'deal_id' => $deal->id, 'kind' => 'payout_received', 'amount_minor' => 700000]);
    }

    public function test_payout_method_is_masked_to_last_two_digits(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($creator)->post("/deals/{$deal->id}/payout/method", ['type' => 'bkash', 'account_ref' => '01712345678'])
            ->assertRedirect();
        $this->actingAs($creator)->get("/deals/{$deal->id}/payout")->assertOk()
            ->assertSee('****78')
            ->assertDontSee('01712345678');
    }

    public function test_gateway_fee_is_recorded_separately_from_the_deal_amount(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);

        $this->assertSame(25000, $deal->gateway_fee_minor); // SSLCommerz stub 2.5% of BDT 10,000
        $this->assertDatabaseHas('payments', ['deal_id' => $deal->id, 'gateway' => 'sslcommerz', 'amount_minor' => 1000000, 'fee_minor' => 25000, 'status' => 'succeeded']);
        $this->assertDatabaseHas('wallet_ledger', ['user_id' => $brand->id, 'deal_id' => $deal->id, 'kind' => 'escrow_funded']);
    }

    public function test_milestone_payouts_release_separately(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000, [], 'split_50_50');

        $this->assertCount(2, $deal->payouts);
        $this->assertSame(350000, $deal->payouts[0]->amount_minor);
        $this->assertSame(350000, $deal->payouts[1]->amount_minor);

        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();

        // The payout-confirm routes sit behind the deal-close gate.
        $this->answerSource($creator, 'deal_close');

        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$deal->payouts[0]->id}/confirm")->assertRedirect();
        $this->assertNotSame('paid_out', $deal->fresh()->status);

        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$deal->payouts[1]->id}/confirm")->assertRedirect();
        $this->assertSame('paid_out', $deal->fresh()->status);
    }
}
