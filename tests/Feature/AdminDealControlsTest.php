<?php

namespace Tests\Feature;

use App\Domain\Deals\DraftService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\Report;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 8a #66-69: payment-status correction, due releases, drafts, flags, campaigns. */
class AdminDealControlsTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private Admin $admin;

    private User $brand;

    private User $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $this->creator = $this->makeUser('Creator', 'creator@example.com');
    }

    private function unfundedDeal(): Deal
    {
        $campaign = $this->makeCampaign($this->brand);

        return $this->hireDeal($this->applyTo($this->creator, $campaign));
    }

    private function correct(Deal $deal, string $status)
    {
        return $this->actingAs($this->admin, 'admin')->post(route('admin.deals.payment-status', $deal), [
            'status' => $status, 'reason' => 'Bank transfer confirmed by phone', 'confirm' => '1',
        ]);
    }

    public function test_deal_controls_page_loads(): void
    {
        $deal = $this->fundedDeal($this->brand, $this->creator);

        $this->actingAs($this->admin, 'admin')->get(route('admin.deals.show', $deal))
            ->assertOk()->assertSee('Correct payment status')->assertSee('Run due releases now');
    }

    public function test_manual_funded_uses_escrow_and_writes_a_ledger_entry(): void
    {
        $deal = $this->unfundedDeal();
        $this->correct($deal, 'funded')->assertRedirect(route('admin.deals.show', $deal));

        $this->assertSame('funded', $deal->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', ['deal_id' => $deal->id, 'kind' => 'escrow_funded']);
        $this->assertDatabaseHas('escrow_holds', ['deal_id' => $deal->id, 'status' => 'held']);
        $log = AdminAuditLog::query()->where('action', 'deal.payment_status')->firstOrFail();
        $this->assertSame(['awaiting_escrow', 'funded'], $log->changes['status']);
    }

    public function test_manual_refund_returns_the_held_amount_through_the_ledger(): void
    {
        $deal = $this->fundedDeal($this->brand, $this->creator);
        $held = (int) $deal->escrowHolds()->sum('amount_minor');

        $this->correct($deal, 'refunded')->assertRedirect();

        $this->assertSame('refunded', $deal->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', ['deal_id' => $deal->id, 'kind' => 'refund', 'amount_minor' => $held]);
        $this->assertSame(0, $deal->escrowHolds()->where('status', 'held')->count());
    }

    public function test_manual_release_and_cancel_write_ledger_rows(): void
    {
        $funded = $this->fundedDeal($this->brand, $this->creator);
        $this->correct($funded, 'released')->assertRedirect();
        $this->assertSame('released', $funded->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', ['deal_id' => $funded->id, 'kind' => 'adjustment', 'amount_minor' => 0]);

        $unfunded = $this->unfundedDeal();
        $this->correct($unfunded, 'cancelled')->assertRedirect();
        $this->assertSame('cancelled', $unfunded->fresh()->status);
        $this->assertDatabaseHas('wallet_ledger', ['deal_id' => $unfunded->id, 'kind' => 'adjustment']);
    }

    public function test_an_impossible_correction_is_refused_and_changes_nothing(): void
    {
        $deal = $this->unfundedDeal();
        $this->correct($deal, 'refunded')->assertSessionHasErrors('status');

        $this->assertSame('awaiting_escrow', $deal->fresh()->status);
        $this->assertSame(0, WalletLedgerEntry::query()->where('deal_id', $deal->id)->count());
        $this->assertSame(0, AdminAuditLog::query()->count());
    }

    public function test_correction_needs_a_reason_and_confirmation(): void
    {
        $deal = $this->unfundedDeal();
        $this->actingAs($this->admin, 'admin')->post(route('admin.deals.payment-status', $deal), ['status' => 'funded'])
            ->assertSessionHasErrors(['reason', 'confirm']);
        $this->assertSame('awaiting_escrow', $deal->fresh()->status);
    }

    public function test_admin_can_run_due_releases_and_it_is_audited(): void
    {
        $deal = $this->approvedDeal($this->brand, $this->creator);
        $this->travel(8)->days();

        $this->actingAs($this->admin, 'admin')->from(route('admin.deals.show', $deal))
            ->post(route('admin.payouts.release-due'), ['reason' => 'Scheduler was down'])
            ->assertRedirect(route('admin.deals.show', $deal));

        $this->assertSame('ready', $deal->payouts()->value('status'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'payouts.release_due']);
    }

    public function test_admin_approves_a_draft_with_a_note(): void
    {
        $deal = $this->fundedDeal($this->brand, $this->creator);
        app(DraftService::class)->submitDraft($deal, 'deals/x/draft.mp4', 'Draft');

        $this->actingAs($this->admin, 'admin')->post(route('admin.deals.draft.approve', $deal), ['note' => 'Brand asked support to approve'])
            ->assertRedirect(route('admin.deals.show', $deal));

        $this->assertSame('in_hold', $deal->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'draft.approve', 'target_id' => $deal->id]);
    }

    public function test_admin_rejects_a_draft_and_clears_a_flag(): void
    {
        $deal = $this->fundedDeal($this->brand, $this->creator);
        app(DraftService::class)->submitDraft($deal, 'deals/x/draft.mp4', 'Draft');
        Report::create(['deal_id' => $deal->id, 'reporter_id' => $this->brand->id, 'reason' => 'Suspicious draft', 'status' => 'open']);
        $this->assertTrue(app(DraftService::class)->isFlagged($deal));

        $this->actingAs($this->admin, 'admin')->post(route('admin.deals.clear-flag', $deal), ['note' => 'Checked the draft'])
            ->assertRedirect();
        $this->assertFalse(app(DraftService::class)->isFlagged($deal->fresh()));
        $this->assertDatabaseHas('reports', ['deal_id' => $deal->id, 'status' => 'actioned', 'handled_by_admin_id' => $this->admin->id]);

        $this->actingAs($this->admin, 'admin')->post(route('admin.deals.draft.reject', $deal), ['note' => 'Logo is missing'])
            ->assertRedirect();
        $this->assertNotSame('draft_submitted', $deal->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'draft.clear_flag']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'draft.reject']);
    }

    public function test_paused_campaign_is_hidden_and_takes_no_applications(): void
    {
        $campaign = $this->makeCampaign($this->brand, ['title' => 'Winter Food Fest']);
        $this->assertSame(1, Campaign::query()->open()->count());

        $this->actingAs($this->admin, 'admin')->patch(route('admin.campaigns.update', $campaign), [
            'title' => 'Winter Food Fest 2026', 'deadline' => now()->addMonth()->toDateString(),
            'status' => 'paused', 'reason' => 'Brand asked to pause',
        ])->assertRedirect(route('admin.campaigns.edit', $campaign));

        $campaign->refresh();
        $this->assertSame('paused', $campaign->status);
        $this->assertSame('Winter Food Fest 2026', $campaign->title);
        $this->assertSame(0, Campaign::query()->open()->count());

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->get('/campaigns')->assertOk()->assertDontSee('Winter Food Fest 2026');
        $this->actingAs($this->creator)->post(route('campaigns.apply', $campaign), ['quoted_rate' => 5000, 'message' => 'Hello there'])
            ->assertForbidden();

        $log = AdminAuditLog::query()->where('action', 'campaign.update')->firstOrFail();
        $this->assertSame(['open', 'paused'], $log->changes['status']);
    }
}
