<?php

namespace Tests\Feature;

use App\Models\ReferralLedger;
use App\Services\Admin\ReferralLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReferralLedgerTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    private function makeRow(): ReferralLedger
    {
        [$brandUser, $brand] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $first = $this->makeCreator('First Person')[0];
        $holder = $this->makeCreator('Holder Person')[0];
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);

        return (new ReferralLedgerService)->snapshotForDeal($deal, $first->id, $holder->id, 1);
    }

    public function test_guest_is_redirected_from_the_ledger(): void
    {
        $this->get('/admin/ledger')->assertRedirect('/admin/login');
    }

    public function test_brand_user_cannot_open_the_ledger(): void
    {
        [$brandUser] = $this->makeBrand();

        $this->actingAs($brandUser)->get('/admin/ledger')->assertRedirect('/admin/login');
    }

    public function test_admin_sees_ledger_rows(): void
    {
        $row = $this->makeRow();
        $admin = $this->makeAdmin();
        $reference = ReferralLedger::with('deal')->find($row->id)->deal->reference;

        $this->actingAs($admin, 'admin')->get('/admin/ledger')
            ->assertOk()
            ->assertSee($reference)
            ->assertSee('Deal 1')
            ->assertSee('Ledger')
            // WS-6 row: total rate, deal amount, total, unallocated cap,
            // and each tier's name, rate and amount. No decaying rate.
            ->assertSee('Total rate 20%')
            ->assertSee('Deal amount BDT 10,000')
            ->assertSee('Total BDT 2,000')
            ->assertSee('Unallocated cap (platform retained) BDT 0')
            ->assertSee('First: First Person (10%')
            ->assertSee('Position: Holder Person (10%')
            ->assertDontSee('Decaying rate');
    }

    public function test_admin_snapshot_records_the_ws6_split_with_platform_retained(): void
    {
        [$brandUser, $brand] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $first = $this->makeCreator('First Person')[0];
        $holder = $this->makeCreator('Holder Person')[0];
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);

        // Deal 2: first 1%, position flat 10%, 9% of cap retained.
        $row = (new ReferralLedgerService)->snapshotForDeal($deal, $first->id, $holder->id, 2);

        $this->assertSame(2, $row->deal_number);
        $this->assertSame(1_000_000, (int) $row->amount_minor);
        $this->assertSame(100, $row->first_bps);
        $this->assertSame(1000, $row->position_bps);
        $this->assertSame(10_000, $row->first_minor);
        $this->assertSame(100_000, $row->position_minor);
        $this->assertSame(110_000, $row->total_minor);
        $this->assertSame(90_000, $row->platform_retained_minor);
        // Mirrored legacy fields.
        $this->assertSame(2, $row->decay_deal_no);
        $this->assertSame(1100, $row->decaying_rate_bps);
        $this->assertSame(10_000, $row->first_referrer_share_minor);
        $this->assertSame(100_000, $row->position_holder_share_minor);
        $this->assertSame(110_000, $row->total_referral_minor);
    }

    public function test_admin_snapshot_same_person_both_tiers_pays_first_only(): void
    {
        [$brandUser, $brand] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $person = $this->makeCreator('Same Person')[0];
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);

        $row = (new ReferralLedgerService)->snapshotForDeal($deal, $person->id, $person->id, 1);

        $this->assertSame(100_000, $row->first_minor);
        $this->assertSame(0, $row->position_bps);
        $this->assertSame(0, $row->position_minor);
        $this->assertSame(100_000, $row->total_minor);
        $this->assertSame(100_000, $row->platform_retained_minor);
        $this->assertSame(1000, $row->decaying_rate_bps);
    }

    public function test_admin_marks_a_row_as_paid(): void
    {
        $row = $this->makeRow();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ledger.mark-paid', $row))
            ->assertRedirect(route('admin.ledger.index'));

        $this->assertDatabaseHas('referral_ledger', ['id' => $row->id, 'status' => 'paid']);
        $this->assertNotNull($row->fresh()->paid_at);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'ledger.mark_paid']);
    }

    public function test_brand_and_creator_screens_never_mention_the_ledger(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();

        $this->actingAs($brandUser)->get('/brand/crm')->assertOk()
            ->assertDontSee('referral')->assertDontSee('ledger')
            ->assertDontSee('Referral')->assertDontSee('Ledger');
        $this->actingAs($creatorUser)->get('/creator/bio')->assertOk()
            ->assertDontSee('referral')->assertDontSee('ledger')
            ->assertDontSee('Referral')->assertDontSee('Ledger');
    }
}
