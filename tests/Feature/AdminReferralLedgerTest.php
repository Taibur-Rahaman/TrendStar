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
            ->assertSee('Ledger');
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
