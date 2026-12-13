<?php

namespace Tests\Feature;

use App\Domain\Deals\DealTimeline;
use App\Domain\Money\CommissionCalculator;
use App\Domain\Referral\ReferralService;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Scope B (Batch 2): money rates are editable on /admin/settings/commission.
 * An admin edit must persist, reach the payout code (CommissionCalculator,
 * DealTimeline, referral cap) and be audit-logged old -> new.
 */
class AdminCommissionSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'name' => 'Ops',
            'email' => 'ops@trendstar.test',
            'password' => 'a-long-admin-secret',
        ]);
    }

    private function patchAsAdmin(array $data)
    {
        return $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.commission.update'), $data);
    }

    public function test_admin_can_update_a_rate_and_payout_code_reads_the_new_value(): void
    {
        $this->patchAsAdmin([
            'creator_commission_percent' => 25,
            'monthly_cashback_percent' => 5,
        ])->assertRedirect(route('admin.settings.commission.index'));

        // Persisted in admin_settings …
        $this->assertSame(25, AdminSetting::get('trendstar.creator_commission_percent'));
        $this->assertSame(5, AdminSetting::get('trendstar.monthly_cashback_percent'));

        // … and visible to the payout code in the same request.
        $this->assertSame(25, config('trendstar.creator_commission_percent'));

        // ৳100.00, 2nd deal of the month: 25% commission, 5% cashback.
        $split = CommissionCalculator::fromConfig()->split(10000, 2);
        $this->assertSame(2500, $split->commissionMinor);
        $this->assertSame(500, $split->cashbackMinor);
        $this->assertSame(8000, $split->creatorNetMinor);
    }

    public function test_admin_can_update_hold_days_and_draft_hours(): void
    {
        $this->patchAsAdmin([
            'payout_hold_days' => 3,
            'draft_review_hours' => 24,
            'draft_auto_approve_hours' => 12,
        ])->assertRedirect(route('admin.settings.commission.index'));

        $this->assertSame(3, AdminSetting::get('trendstar.payout_hold_days'));

        $at = CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC');
        $this->assertSame('2026-12-09 10:00:00', DealTimeline::payoutReleaseAt($at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 10:00:00', DealTimeline::draftReviewDueAt($at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06 22:00:00', DealTimeline::autoApproveAt($at)->format('Y-m-d H:i:s'));
    }

    public function test_referral_cap_percent_is_stored_as_percent_and_applied_as_bps(): void
    {
        $this->patchAsAdmin(['referral_total_cap_bps' => 8])
            ->assertRedirect(route('admin.settings.commission.index'));

        $this->assertSame(8, AdminSetting::get('referral_total_cap_bps'));
        $this->assertSame(800, config('referral.cap_bps'));
        $this->assertSame(800, config('trendstar.referral.total_cap_bps'));
    }

    public function test_invalid_percent_is_rejected_and_nothing_is_saved(): void
    {
        foreach ([101, -5] as $bad) {
            $this->patchAsAdmin(['creator_commission_percent' => $bad])
                ->assertSessionHasErrors('creator_commission_percent');
        }

        $this->assertNull(AdminSetting::get('trendstar.creator_commission_percent'));
        $this->assertSame(30, config('trendstar.creator_commission_percent'));
        $this->assertSame(3000, CommissionCalculator::fromConfig()->split(10000, 2)->commissionMinor);
    }

    public function test_invalid_days_and_hours_are_rejected_and_nothing_is_saved(): void
    {
        foreach (['payout_hold_days' => 0, 'draft_review_hours' => -1] as $key => $bad) {
            $this->patchAsAdmin([$key => $bad])->assertSessionHasErrors($key);
        }

        // Non-integer values are rejected too.
        $this->patchAsAdmin(['payout_hold_days' => 1.5])->assertSessionHasErrors('payout_hold_days');
        $this->patchAsAdmin(['draft_review_hours' => 'three'])->assertSessionHasErrors('draft_review_hours');

        $this->assertNull(AdminSetting::get('trendstar.payout_hold_days'));
        $this->assertNull(AdminSetting::get('trendstar.draft_review_hours'));
        $this->assertSame(7, config('trendstar.payout_hold_days'));
        $this->assertSame(72, config('trendstar.draft_review_hours'));
    }

    public function test_cross_field_cashback_above_commission_is_rejected(): void
    {
        // Audit L3: cashback > commission makes CommissionCalculator throw,
        // which would 500 every money flow until the settings are fixed.
        // The save must be refused and nothing stored.
        $this->patchAsAdmin(['monthly_cashback_percent' => 40])
            ->assertSessionHasErrors('locked');

        $this->assertNull(AdminSetting::get('trendstar.monthly_cashback_percent'));
        $this->assertSame(10, config('trendstar.monthly_cashback_percent'));
        $this->assertSame(1000, CommissionCalculator::fromConfig()->split(10000, 2)->cashbackMinor);
    }

    public function test_lowering_commission_below_stored_cashback_is_rejected(): void
    {
        $this->patchAsAdmin(['monthly_cashback_percent' => 10])
            ->assertRedirect(route('admin.settings.commission.index'));

        // Partial saves cannot create an invalid pair in either direction:
        // the stored cashback (10%) caps how low the commission may go.
        $this->patchAsAdmin(['creator_commission_percent' => 5])
            ->assertSessionHasErrors('locked');

        $this->assertSame(30, config('trendstar.creator_commission_percent'));
        $this->assertSame(3000, CommissionCalculator::fromConfig()->split(10000, 2)->commissionMinor);
    }

    public function test_equal_cashback_and_commission_is_allowed(): void
    {
        $this->patchAsAdmin([
            'creator_commission_percent' => 10,
            'monthly_cashback_percent' => 10,
        ])->assertRedirect(route('admin.settings.commission.index'));

        $split = CommissionCalculator::fromConfig()->split(10000, 2);
        $this->assertSame(1000, $split->commissionMinor);
        $this->assertSame(1000, $split->cashbackMinor);
    }

    public function test_brand_fee_and_cashback_start_reach_the_calculator(): void
    {
        $this->patchAsAdmin([
            'brand_fee_percent' => 5,
            'cashback_from_deal_number' => 3,
        ])->assertRedirect(route('admin.settings.commission.index'));

        // Deal 2 of the month: brand fee applies, cashback does not yet.
        $early = CommissionCalculator::fromConfig()->split(10000, 2);
        $this->assertSame(500, $early->brandFeeMinor);
        $this->assertSame(0, $early->cashbackMinor);

        // Deal 3: cashback starts.
        $this->assertSame(1000, CommissionCalculator::fromConfig()->split(10000, 3)->cashbackMinor);
    }

    public function test_referral_cap_reaches_the_referral_service(): void
    {
        $this->patchAsAdmin(['referral_total_cap_bps' => 8])
            ->assertRedirect(route('admin.settings.commission.index'));

        // Deal 1, both tiers present, cap lowered to 8%: the first tier
        // is allocated first and takes the whole cap; position gets 0.
        $split = ReferralService::fromConfig()->split(10000, 1, true, true);
        $this->assertSame(800, $split->capMinor);
        $this->assertSame(800, $split->firstBps);
        $this->assertSame(0, $split->positionBps);
        $this->assertSame(800, $split->firstMinor);
        $this->assertSame(0, $split->positionMinor);
        $this->assertSame(0, $split->platformRetainedMinor());
    }

    public function test_each_change_creates_an_audit_entry_with_old_and_new_value(): void
    {
        $this->patchAsAdmin(['creator_commission_percent' => 25])
            ->assertRedirect(route('admin.settings.commission.index'));

        $entry = AdminAuditLog::where('admin_id', $this->admin->id)
            ->where('action', 'settings.update')
            ->whereNotNull('changes')
            ->latest('id')
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame([30, 25], $entry->changes['creator_commission_percent']);
    }

    public function test_non_admin_cannot_reach_the_endpoint(): void
    {
        // Guest.
        $this->patch(route('admin.settings.commission.update'), ['creator_commission_percent' => 25])
            ->assertRedirect('/admin/login');

        // Signed-in marketplace user (wrong guard).
        $user = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'secret123A']);
        $this->actingAs($user)
            ->patch(route('admin.settings.commission.update'), ['creator_commission_percent' => 25])
            ->assertRedirect('/admin/login');

        $this->assertNull(AdminSetting::get('trendstar.creator_commission_percent'));
        $this->assertSame(30, config('trendstar.creator_commission_percent'));
    }

    public function test_commission_page_shows_editable_money_fields(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.commission.index'))
            ->assertOk()
            ->assertSee('Money rules')
            ->assertSee('name="creator_commission_percent"', false)
            ->assertSee('name="payout_hold_days"', false)
            ->assertSee('name="referral_total_cap_bps"', false);
    }

    public function test_ws6_referral_rates_are_live_but_locked_in_the_display(): void
    {
        $display = (new \App\Services\Admin\CommissionSettings)->display();

        $this->assertSame('10% of deal (locked)', $display['Referral first deal']);
        $this->assertSame('1% of deal (locked)', $display['Referral later deals']);
        $this->assertSame('10% of deal (locked)', $display['Referral position holder']);
        $this->assertSame('20% of deal', $display['Total cap']);

        // Shown read-only on the page; no form field can change them.
        $html = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.commission.index'))
            ->assertOk()
            ->assertSee('Referral first deal')
            ->assertSee('10% of deal (locked)')
            ->assertSee('Referral later deals')
            ->assertSee('1% of deal (locked)')
            ->assertSee('Referral position holder')
            ->getContent();

        foreach (['referral_first_deal', 'first_deal_bps', 'later_deal_bps', 'position_bps', 'referral_decay'] as $locked) {
            $this->assertStringNotContainsString('name="'.$locked, $html);
        }
    }
}
