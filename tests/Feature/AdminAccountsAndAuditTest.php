<?php

namespace Tests\Feature;

use App\Domain\Referral\ClaimService;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\BrandProfile;
use App\Models\CrmIssue;
use App\Models\ReferralPayout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Brief 8a #74-78 and the audit calls added to existing admin actions. */
class AdminAccountsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function super(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);
    }

    private function regular(): Admin
    {
        return Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    public function test_only_a_super_admin_can_create_admins(): void
    {
        $this->actingAs($this->regular(), 'admin')->post(route('admin.admins.store'), [
            'name' => 'New', 'email' => 'new@trendstar.test', 'password' => 'another-long-secret',
        ])->assertForbidden();
        $this->assertDatabaseMissing('admins', ['email' => 'new@trendstar.test']);

        $this->actingAs($this->super(), 'admin')->post(route('admin.admins.store'), [
            'name' => 'New', 'email' => 'new@trendstar.test', 'password' => 'another-long-secret',
        ])->assertRedirect();
        $this->assertDatabaseHas('admins', ['email' => 'new@trendstar.test', 'is_super' => false]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.create']);
    }

    public function test_disabled_admin_cannot_sign_in_until_re_enabled(): void
    {
        $super = $this->super();
        $ops = $this->regular();

        $this->actingAs($super, 'admin')->post(route('admin.admins.disable', $ops->id), ['reason' => 'Left the team'])->assertRedirect();
        $this->assertSoftDeleted('admins', ['id' => $ops->id]);

        $this->app['auth']->forgetGuards();
        $this->post('/admin/login', ['email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->assertGuest('admin');

        $this->actingAs($super, 'admin')->post(route('admin.admins.enable', $ops->id), ['reason' => 'Back on the team'])->assertRedirect();
        $this->assertNotSoftDeleted('admins', ['id' => $ops->id]);
        $this->assertSame(['admin.disable', 'admin.login_failed', 'admin.enable'], AdminAuditLog::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_super_admin_cannot_disable_self_or_the_last_super(): void
    {
        $super = $this->super();

        $this->actingAs($super, 'admin')->post(route('admin.admins.disable', $super->id), ['reason' => 'Oops'])
            ->assertSessionHasErrors('reason');
        $this->assertNotSoftDeleted('admins', ['id' => $super->id]);
    }

    public function test_password_reset_and_own_password_change(): void
    {
        $super = $this->super();
        $ops = $this->regular();

        $this->actingAs($super, 'admin')->post(route('admin.admins.password', $ops->id), [
            'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('brand-new-secret-1', $ops->fresh()->password));

        $this->actingAs($ops->fresh(), 'admin')->post(route('admin.account.password'), [
            'current_password' => 'wrong', 'password' => 'brand-new-secret-2', 'password_confirmation' => 'brand-new-secret-2',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($ops->fresh(), 'admin')->post(route('admin.account.password'), [
            'current_password' => 'brand-new-secret-1', 'password' => 'brand-new-secret-2', 'password_confirmation' => 'brand-new-secret-2',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('brand-new-secret-2', $ops->fresh()->password));

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.password_reset', 'target_id' => $ops->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.password_change', 'target_id' => $ops->id]);

        // A regular admin cannot reset someone else.
        $this->actingAs($ops->fresh(), 'admin')->post(route('admin.admins.password', $super->id), [
            'password' => 'brand-new-secret-3', 'password_confirmation' => 'brand-new-secret-3',
        ])->assertForbidden();
    }

    public function test_audit_viewer_filters_by_admin_action_date_and_subject(): void
    {
        $super = $this->super();
        $ops = $this->regular();
        AdminAuditLog::create(['admin_id' => $super->id, 'action' => 'user.ban', 'target_type' => User::class, 'target_id' => 7]);
        AdminAuditLog::create(['admin_id' => $ops->id, 'action' => 'campaign.update', 'target_type' => 'App\Models\Campaign', 'target_id' => 3]);

        $this->actingAs($super, 'admin')->get(route('admin.audit.index', ['admin_id' => $ops->id]))
            ->assertOk()->assertSee('campaign.update')->assertDontSee('user.ban</td>', false);

        $this->actingAs($super, 'admin')->get(route('admin.audit.index', ['action' => 'user.ban', 'subject' => 'User', 'subject_id' => 7, 'from' => now()->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()->assertSee('User #7');

        $this->actingAs($super, 'admin')->get(route('admin.audit.index', ['from' => now()->addDay()->toDateString()]))
            ->assertOk()->assertSee('No entries match.');
    }

    public function test_existing_admin_actions_now_write_audit_rows(): void
    {
        $admin = $this->super();
        $owner = User::factory()->create(['name' => 'Brand Owner']);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();
        $claimant = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $holder = User::factory()->create(['name' => 'Karim Hasan', 'phone' => '+8801812345678']);

        // Claim verify + reject
        $claim = app(ClaimService::class)->submit($brand->refresh(), $claimant, ['claimant_name' => 'Rahim Uddin', 'claimant_phone' => '01712345678']);
        $this->actingAs($admin, 'admin')->post(route('admin.referral.claims.verify', $claim))->assertRedirect();
        $other = app(ClaimService::class)->submit($brand->refresh(), $holder, ['claimant_name' => 'Karim Hasan', 'claimant_phone' => '01812345678']);
        $this->actingAs($admin, 'admin')->post(route('admin.referral.claims.reject', $other))->assertRedirect();

        // Partner reassign (the one primary partner-change page)
        $this->actingAs($admin, 'admin')->post(route('admin.referral.partner.reassign', $brand), ['partner_user_id' => $holder->id, 'reason' => 'New manager'])
            ->assertRedirect(route('admin.referral.partner.show', $brand));

        // Payout mark-paid
        $payout = ReferralPayout::create(['user_id' => $claimant->id, 'period_month' => now()->format('Y-m'), 'total_minor' => 1000, 'status' => 'pending']);
        $this->actingAs($admin, 'admin')->post(route('admin.referral.payouts.mark-paid', $payout), ['payout_channel' => 'bKash', 'external_reference' => 'TXN-1'])
            ->assertRedirect();

        // Bio re-check run
        $this->actingAs($admin, 'admin')->post(route('admin.bio.recheck'))->assertRedirect();

        // CRM reply
        $issue = CrmIssue::create(['brand_profile_id' => $brand->id, 'created_by_user_id' => $owner->id, 'title' => 'Help', 'body' => 'Body.', 'category' => 'payment', 'status' => 'open']);
        $this->actingAs($admin, 'admin')->post(route('admin.crm.comments.store', $issue), ['body' => 'We are on it.'])->assertRedirect();

        foreach (['referral.claim_verify', 'referral.claim_reject', 'referral.partner_reassign', 'referral.payout_mark_paid', 'bio.recheck_run', 'crm.comment'] as $action) {
            $this->assertDatabaseHas('admin_audit_logs', ['action' => $action, 'admin_id' => $admin->id]);
        }
    }

    public function test_old_partner_assign_route_is_removed_and_history_page_is_read_only(): void
    {
        $admin = $this->super();
        $owner = User::factory()->create();
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();

        $html = $this->actingAs($admin, 'admin')->get(route('admin.partners.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.referral.partner.show', $brand), $html);
        $this->assertStringContainsString('Read-only history', $html);
        // #61/#62 reconciliation: the history-only assign endpoint is gone;
        // the per-brand reassign route is the single partner-change path.
        $this->assertFalse(app('router')->has('admin.partners.store'));
        $this->assertTrue(app('router')->has('admin.referral.partner.reassign'));
    }

    public function test_every_new_admin_page_is_linked_in_the_nav_and_loads(): void
    {
        $admin = $this->super();
        $nav = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();

        foreach ([
            'admin.users.index', 'admin.campaigns.index', 'admin.subscriptions.index', 'admin.settings.platform.index',
            'admin.clipping.floors', 'admin.clipping.flags', 'admin.admins.index', 'admin.audit.index',
            'admin.referral.claims.index', 'admin.referral.payouts.index',
        ] as $name) {
            $this->assertStringContainsString('href="'.route($name).'"', $nav, $name);
            $this->actingAs($admin, 'admin')->get(route($name))->assertOk();
        }
    }
}
