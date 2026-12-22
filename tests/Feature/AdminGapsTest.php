<?php

namespace Tests\Feature;

use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminSetting;
use App\Models\BrandProfile;
use App\Models\ReferralLedger;
use App\Models\User;
use App\Services\Admin\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Admin-gap closure (admin79 re-audit): #13 referral payout hold editable,
 * #18 Sponsor Premium price editable, #34/#59 audit-log gaps.
 */
class AdminGapsTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    /** Current form values of a group, with overrides (same pattern as PlatformSettingsTest). */
    private function save(string $group, array $overrides)
    {
        $input = [];
        foreach (PlatformSettings::group($group) as $key => $def) {
            $value = PlatformSettings::formValue($key);
            $input[$key] = $def['type'] === 'bool' ? ($value ? '1' : '0') : $value;
        }

        return $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.platform.update', $group), array_merge($input, $overrides));
    }

    private function ledgerRow(User $payee, int $finalisedDaysAgo, int $firstMinor = 50000): ReferralLedger
    {
        $brandUser = $this->makeUser('Brand Owner', 'brand-'.uniqid().'@example.com');
        $creator = $this->makeUser('Creator', 'creator-'.uniqid().'@example.com');
        $deal = $this->fundedDeal($brandUser, $creator);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $brandUser->id;
        $brand->save();

        return ReferralLedger::create([
            'deal_id' => $deal->id,
            'brand_profile_id' => $brand->id,
            'decay_deal_no' => 1,
            'decaying_rate_bps' => 1000,
            'first_referrer_user_id' => $payee->id,
            'first_minor' => $firstMinor,
            'position_minor' => 0,
            'status' => ReferralLedger::STATUS_PENDING,
            'finalised_at' => now()->subDays($finalisedDaysAgo),
        ]);
    }

    public function test_referral_payout_hold_is_editable_audited_and_enforced(): void
    {
        // Default unchanged: 7 days, shown as an editable field.
        $this->assertSame(7, (int) config('referral.payout_hold_days'));
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.platform.index', ['group' => 'reviews']))
            ->assertOk()->assertSee('name="referral_payout_hold_days"', false);

        // A row finalised 3 days ago is inside the default 7-day hold.
        $payee = User::factory()->create();
        $row = $this->ledgerRow($payee, 3);
        $period = $row->finalised_at->format('Y-m');
        $this->assertCount(0, app(ReferralLedgerService::class)->aggregateMonthlyPayouts($period));

        // Shorten the hold to 2 days through the admin settings surface.
        $this->save('reviews', ['referral_payout_hold_days' => 2])->assertRedirect();
        $this->assertSame(2, (int) config('referral.payout_hold_days'));
        $this->assertSame(2, AdminSetting::get('platform.referral_payout_hold_days'));
        $log = AdminAuditLog::query()->where('action', 'settings.platform.update')->sole();
        $this->assertSame([7, 2], $log->changes['referral_payout_hold_days']);

        // Boot override reapplies over the config file default.
        config(['referral.payout_hold_days' => 7]);
        PlatformSettings::applyOverrides();
        $this->assertSame(2, (int) config('referral.payout_hold_days'));

        // Enforcement reads the overridden value: the same row now pays out.
        $payouts = app(ReferralLedgerService::class)->aggregateMonthlyPayouts($period);
        $this->assertCount(1, $payouts);
        $this->assertSame(50000, (int) $payouts->sole()->total_minor);
        $this->assertSame($payee->id, (int) $payouts->sole()->user_id);

        // Bounds are validated.
        $this->save('reviews', ['referral_payout_hold_days' => -1])->assertSessionHasErrors('referral_payout_hold_days');
        $this->save('reviews', ['referral_payout_hold_days' => 366])->assertSessionHasErrors('referral_payout_hold_days');
        $this->assertSame(2, (int) config('referral.payout_hold_days'));
    }

    public function test_sponsor_premium_price_is_editable_like_the_other_plans(): void
    {
        // Defaults unchanged.
        $this->assertSame(99900, SubscriptionPlan::SponsorPremium->priceMinor());
        $this->assertFalse(SubscriptionPlan::SponsorPremium->isPriceUndecided());

        // Editable field on the subscriptions group; no read-only price row.
        $html = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.platform.index', ['group' => 'subscriptions']))
            ->assertOk()->assertSee('name="sponsor_premium_price_minor"', false)->getContent();
        $this->assertStringNotContainsString('BDT 999 / month', $html);

        $this->save('subscriptions', ['sponsor_premium_price_minor' => 129900])->assertRedirect();
        $this->assertSame(129900, SubscriptionPlan::SponsorPremium->priceMinor());
        $this->assertFalse(SubscriptionPlan::SponsorPremium->isPriceUndecided());
        $this->assertSame(129900, AdminSetting::get('platform.sponsor_premium_price_minor'));
        $log = AdminAuditLog::query()->where('action', 'settings.platform.update')->sole();
        $this->assertSame([99900, 129900], $log->changes['sponsor_premium_price_minor']);

        // Boot override reapplies over the config file default.
        config(['trendstar.subscriptions.sponsor_premium.price_minor' => 99900]);
        PlatformSettings::applyOverrides();
        $this->assertSame(129900, SubscriptionPlan::SponsorPremium->priceMinor());

        $this->save('subscriptions', ['sponsor_premium_price_minor' => -1])
            ->assertSessionHasErrors('sponsor_premium_price_minor');
        $this->assertSame(129900, SubscriptionPlan::SponsorPremium->priceMinor());
    }

    public function test_admin_login_and_logout_are_audit_logged(): void
    {
        // A failed attempt against a real admin is audited as
        // admin.login_failed (no credential material).
        $this->post('/admin/login', ['email' => 'ops@trendstar.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $failed = AdminAuditLog::query()->where('action', 'admin.login_failed')->sole();
        $this->assertSame($this->admin->id, (int) $failed->admin_id);
        $this->assertNull($failed->changes);

        $this->post('/admin/login', ['email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret'])
            ->assertRedirect('/admin');
        $login = AdminAuditLog::query()->where('action', 'admin.login')->sole();
        $this->assertSame($this->admin->id, (int) $login->admin_id);
        $this->assertSame(Admin::class, $login->target_type);
        $this->assertSame($this->admin->id, (int) $login->target_id);
        $this->assertNull($login->changes); // no password or secret is logged
        $this->assertNotNull($this->admin->fresh()->last_login_at);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
        $logout = AdminAuditLog::query()->where('action', 'admin.logout')->sole();
        $this->assertSame($this->admin->id, (int) $logout->admin_id);
        $this->assertSame(Admin::class, $logout->target_type);
        $this->assertSame($this->admin->id, (int) $logout->target_id);
        $this->assertNull($logout->changes);
    }

    public function test_referral_payout_aggregate_is_audit_logged(): void
    {
        $payee = User::factory()->create();
        $row = $this->ledgerRow($payee, 8); // past the default 7-day hold
        $period = $row->finalised_at->format('Y-m');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.referral.payouts.aggregate'), ['period' => $period])
            ->assertRedirect(route('admin.referral.payouts.index'));

        $log = AdminAuditLog::query()->where('action', 'referral.payout_aggregate')->sole();
        $this->assertSame($this->admin->id, (int) $log->admin_id);
        $this->assertSame($period, $log->changes['period']);
        $this->assertSame(1, $log->changes['payouts']);
        $this->assertSame(50000, $log->changes['total_minor']);
        $this->assertSame(7, $log->changes['payout_hold_days']);
    }
}
