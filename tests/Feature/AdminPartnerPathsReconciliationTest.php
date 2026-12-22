<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\ReferralPartnerHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * #61/#62 reconciliation: one partner-change path only.
 *
 * The former POST /admin/partners assign endpoint wrote partner history
 * without updating the brand's current partner fields that referral
 * money reads, so history could diverge from the partner actually
 * paid. It is removed; the per-brand position-holder reassign is the
 * single change path and /admin/partners is read-only history.
 */
class AdminPartnerPathsReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);
    }

    private function brand(): BrandProfile
    {
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = User::factory()->create()->id;
        $brand->save();

        return $brand;
    }

    public function test_duplicate_assign_endpoint_is_gone_and_changes_nothing(): void
    {
        $admin = $this->admin();
        $brand = $this->brand();
        $partner = User::factory()->create();

        $this->assertFalse(app('router')->has('admin.partners.store'));

        // The old payload shape must not create history or move the
        // partner money reads, for either role.
        foreach (['position_holder', 'first_referrer'] as $role) {
            $this->actingAs($admin, 'admin')->post('/admin/partners', [
                'brand_profile_id' => $brand->id,
                'partner_user_id' => $partner->id,
                'partner_role' => $role,
                'from_date' => now()->toDateString(),
                'change_reason' => 'duplicate path probe',
            ])->assertStatus(405);
        }

        $this->assertSame(0, ReferralPartnerHistory::count());
        $brand->refresh();
        $this->assertNull($brand->current_position_holder_user_id);
        $this->assertNull($brand->current_first_referrer_user_id);
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'partner.assign']);
    }

    public function test_single_reassign_path_updates_money_fields_history_and_audit(): void
    {
        $admin = $this->admin();
        $brand = $this->brand();
        $first = User::factory()->create(['name' => 'First Referrer', 'phone' => '+8801711111111']);
        $brand->forceFill(['current_first_referrer_user_id' => $first->id])->save();
        $holder = User::factory()->create(['name' => 'New Holder', 'phone' => '+8801822222222']);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.referral.partner.reassign', $brand), ['partner_user_id' => $holder->id, 'reason' => 'Reconciled path'])
            ->assertRedirect(route('admin.referral.partner.show', $brand));

        $brand->refresh();
        $this->assertSame($holder->id, $brand->current_position_holder_user_id);
        $this->assertSame($first->id, $brand->current_first_referrer_user_id, 'first referrer untouched');
        $this->assertNotNull($brand->partner_since);
        $this->assertDatabaseHas('referral_partner_history', [
            'brand_profile_id' => $brand->id,
            'partner_user_id' => $holder->id,
            'partner_role' => 'position_holder',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'referral.partner_reassign', 'admin_id' => $admin->id]);
    }

    public function test_partner_pages_label_the_single_path_and_its_scope(): void
    {
        $admin = $this->admin();
        $brand = $this->brand();
        $first = User::factory()->create(['name' => 'First Referrer']);
        $holder = User::factory()->create(['name' => 'Current Holder']);
        $brand->forceFill([
            'current_first_referrer_user_id' => $first->id,
            'current_position_holder_user_id' => $holder->id,
        ])->save();

        $history = $this->actingAs($admin, 'admin')->get(route('admin.partners.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Read-only history', $history);
        $this->assertStringContainsString('Change a position holder', $history);
        $this->assertStringNotContainsString('name="partner_role"', $history);

        $page = $this->actingAs($admin, 'admin')->get(route('admin.referral.partner.show', $brand))->assertOk()->getContent();
        $this->assertStringContainsString('Position holder — Acme Ltd', $page);
        $this->assertStringContainsString('Current Holder', $page);
        $this->assertStringContainsString('First referrer (not changed here)', $page);
        $this->assertStringContainsString('First Referrer', $page);
        $this->assertStringContainsString('New position holder (user ID)', $page);
        $this->assertStringContainsString('Update position holder', $page);
    }

    public function test_guest_cannot_use_partner_pages(): void
    {
        $brand = $this->brand();

        $this->get(route('admin.partners.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.referral.partner.show', $brand))->assertRedirect(route('admin.login'));
        // No POST route exists at all, guest or admin.
        $this->post('/admin/partners', [])->assertStatus(405);
    }
}
