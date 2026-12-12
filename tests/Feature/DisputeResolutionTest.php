<?php

namespace Tests\Feature;

use App\Domain\Payments\EscrowService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\Dispute;
use App\Models\WalletLedgerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Lane W3 (audit rows #51/#52): dispute resolve outcomes must actually
 * move money. Deals here go through the real flow (hire -> fund ->
 * draft approve), so each approved deal has a real held escrow hold
 * (1,000,000 minor) and a queued creator payout (700,000 minor).
 */
class DisputeResolutionTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function approvedPair(): array
    {
        $brand = $this->makeUser('Brand', 'b-'.uniqid().'@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c-'.uniqid().'@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);

        // The payout-confirm routes sit behind the deal-close gate.
        $this->answerSource($creator, 'deal_close');

        return [$brand, $creator, $deal];
    }

    private function openDispute($deal, $brand): Dispute
    {
        return Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brand->id,
            'reason' => 'quality', 'description' => 'Poor quality.', 'status' => 'open',
        ]);
    }

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'name' => 'Ops Admin',
            'email' => 'ops-'.uniqid().'@trendstar.test',
            'password' => 'a-long-admin-secret',
        ]);
    }

    public function test_admin_refund_moves_the_full_escrow_back_to_the_brand(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();
        $balanceBefore = WalletLedgerEntry::balanceFor($brand->id);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Full refund issued.',
                'refund_amount_minor' => 1000000,
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        // Hold released as a refund, payout voided, deal refunded.
        $this->assertSame('refunded', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertNotNull($deal->escrowHolds()->first()->fresh()->released_at);
        $this->assertSame('cancelled', $deal->payouts()->first()->fresh()->status);
        $this->assertSame('refunded', $deal->fresh()->status);

        // Brand credited the full deal amount (the 2.5% gateway fee is not refunded).
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $brand->id, 'deal_id' => $deal->id,
            'kind' => 'refund', 'amount_minor' => 1000000,
        ]);
        $this->assertSame($balanceBefore + 1000000, WalletLedgerEntry::balanceFor($brand->id));
        // No payout ever reaches the creator.
        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $creator->id, 'deal_id' => $deal->id, 'kind' => 'payout_received',
        ]);

        $this->assertDatabaseHas('disputes', [
            'id' => $dispute->id, 'status' => 'resolved_refund', 'refund_amount_minor' => 1000000,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dispute.resolve', 'target_id' => $dispute->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dispute.refund_executed', 'target_id' => $dispute->id]);
    }

    public function test_admin_refund_without_an_amount_refunds_the_full_escrow(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Full refund issued.',
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        $this->assertSame('refunded', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertSame('refunded', $deal->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $brand->id, 'deal_id' => $deal->id, 'kind' => 'refund', 'amount_minor' => 1000000,
        ]);
        // The executed amount is recorded on the dispute, not left blank.
        $this->assertSame(1000000, $dispute->fresh()->refund_amount_minor);
    }

    public function test_admin_refund_rejects_a_partial_amount_and_moves_nothing(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Half refund.',
                'refund_amount_minor' => 500000,
            ])
            ->assertSessionHasErrors('outcome');

        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertSame('held', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertSame('queued', $deal->payouts()->first()->fresh()->status);
        $this->assertSame('in_hold', $deal->fresh()->status);
        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $brand->id, 'deal_id' => $deal->id, 'kind' => 'refund',
        ]);
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'dispute.refund_executed']);
    }

    public function test_admin_release_moves_the_escrow_to_the_payout_queue_immediately(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_release',
                'resolution' => 'Work was delivered; releasing escrow.',
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        // Hold released early (7-day hold NOT waited out), payout ready.
        $this->assertSame('released', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertNotNull($deal->escrowHolds()->first()->fresh()->released_at);
        $this->assertSame('ready', $deal->payouts()->first()->fresh()->status);
        $this->assertNotNull($deal->payouts()->first()->fresh()->released_at);
        $this->assertSame('released', $deal->fresh()->status);

        // No wallet money moves at release time: the creator is credited
        // only when they confirm receipt.
        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $creator->id, 'deal_id' => $deal->id, 'kind' => 'payout_received',
        ]);
        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $brand->id, 'deal_id' => $deal->id, 'kind' => 'refund',
        ]);
        $this->assertDatabaseHas('disputes', ['id' => $dispute->id, 'status' => 'resolved_release']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dispute.resolve', 'target_id' => $dispute->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dispute.release_executed', 'target_id' => $dispute->id]);

        // The released payout can now be confirmed by the creator, closing the deal.
        $payout = $deal->payouts()->first()->fresh();
        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();
        $this->assertSame('paid_out', $payout->fresh()->status);
        $this->assertSame('paid_out', $deal->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $creator->id, 'deal_id' => $deal->id, 'kind' => 'payout_received', 'amount_minor' => 700000,
        ]);
    }

    public function test_admin_cannot_resolve_the_same_dispute_twice(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Full refund issued.',
                'refund_amount_minor' => 1000000,
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Refund again.',
                'refund_amount_minor' => 1000000,
            ])
            ->assertSessionHasErrors('outcome');

        // Exactly one refund ledger row: no double refund.
        $this->assertSame(1, WalletLedgerEntry::query()
            ->where('user_id', $brand->id)->where('deal_id', $deal->id)->where('kind', 'refund')->count());
        $this->assertSame('resolved_refund', $dispute->fresh()->status);
    }

    public function test_admin_refund_is_blocked_once_the_deal_is_paid_out(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();
        $payout = $deal->payouts()->first()->fresh();
        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();
        $this->assertSame('paid_out', $deal->fresh()->status);

        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Refund after payout.',
                'refund_amount_minor' => 1000000,
            ])
            ->assertSessionHasErrors('outcome');

        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertSame('paid_out', $deal->fresh()->status);
        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $brand->id, 'deal_id' => $deal->id, 'kind' => 'refund',
        ]);
    }

    public function test_admin_release_on_an_already_paid_out_deal_changes_nothing(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();
        $payout = $deal->payouts()->first()->fresh();
        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();
        $this->assertSame('paid_out', $deal->fresh()->status);

        $dispute = $this->openDispute($deal, $brand);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_release',
                'resolution' => 'Release after payout.',
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        // Nothing regresses: the deal stays paid out, the hold stays released.
        $this->assertSame('paid_out', $deal->fresh()->status);
        $this->assertSame('released', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertSame('resolved_release', $dispute->fresh()->status);
    }
}
