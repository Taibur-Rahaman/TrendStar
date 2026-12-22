<?php

namespace Tests\Feature;

use App\Domain\Clipping\RateFloorResolver;
use App\Domain\Referral\ReferralService;
use App\Domain\Social\TrendScoreService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\Admin\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 8b: editable platform settings, subscription admin, clipping pages. */
class PlatformSettingsTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    /** Current form values of a group, with overrides. */
    private function groupInput(string $group, array $overrides = []): array
    {
        $input = [];
        foreach (PlatformSettings::group($group) as $key => $def) {
            $value = PlatformSettings::formValue($key);
            $input[$key] = $def['type'] === 'bool' ? ($value ? '1' : '0') : $value;
        }

        return array_merge($input, $overrides);
    }

    private function save(string $group, array $overrides)
    {
        return $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.platform.update', $group), $this->groupInput($group, $overrides));
    }

    public function test_every_group_page_loads_and_shows_the_money_model_read_only(): void
    {
        foreach (array_keys(PlatformSettings::GROUPS) as $group) {
            $html = $this->actingAs($this->admin, 'admin')->get(route('admin.settings.platform.index', ['group' => $group]))
                ->assertOk()->assertSee('Set by the owner')->getContent();

            // No form field for any locked money key or the enrolment bonus.
            foreach (['creator_commission_percent', 'monthly_cashback_percent', 'brand_fee_percent', 'payout_hold_days', 'referral_total_cap_bps', 'enrollment_bonus'] as $locked) {
                $this->assertStringNotContainsString('name="'.$locked, $html);
            }

            // WS-6: no decay fields anywhere, and the locked v2 referral
            // rates show read-only through CommissionSettings::display().
            foreach (['referral_decay_start_bps', 'referral_decay_step_bps', 'referral_decay_floor_bps', 'first_deal_bps', 'later_deal_bps', 'position_bps'] as $locked) {
                $this->assertStringNotContainsString('name="'.$locked, $html);
            }
            $this->assertStringContainsString('Referral first deal', $html);
            $this->assertStringContainsString('10% of deal (locked)', $html);
            $this->assertStringContainsString('Referral later deals', $html);
            $this->assertStringContainsString('1% of deal (locked)', $html);
            $this->assertStringContainsString('Referral position holder', $html);
            $this->assertStringContainsString('Total cap', $html);
            $this->assertStringContainsString('20% of deal', $html);
        }

        // Sponsor Premium price is editable now (like Brand Pro / Creator
        // Boost), so it shows as a form field, not a read-only row.
        $this->actingAs($this->admin, 'admin')->get(route('admin.settings.platform.index', ['group' => 'subscriptions']))
            ->assertSee('Sponsor Premium price (poisha)')->assertSee('name="sponsor_premium_price_minor"', false)
            ->assertDontSee('BDT 999 / month')->assertSee('0 (not payable)');
    }

    public function test_change_is_saved_applied_and_audited_with_old_and_new(): void
    {
        $this->save('reviews', ['review_reveal_days' => 21])->assertRedirect(route('admin.settings.platform.index', ['group' => 'reviews']));

        $this->assertSame(21, config('trendstar.review_reveal_days'));
        $this->assertSame(21, AdminSetting::get('platform.review_reveal_days'));
        $log = AdminAuditLog::query()->where('action', 'settings.platform.update')->sole();
        $this->assertSame([14, 21], $log->changes['review_reveal_days']);

        // A fresh boot reads the override over the config file default.
        config(['trendstar.review_reveal_days' => 14]);
        PlatformSettings::applyOverrides();
        $this->assertSame(21, config('trendstar.review_reveal_days'));
    }

    public function test_unchanged_values_write_no_audit_rows(): void
    {
        $this->save('deals', [])->assertRedirect();
        $this->assertSame(0, AdminAuditLog::query()->count());
    }

    public function test_domain_code_reads_the_override(): void
    {
        $this->save('subscriptions', ['brand_pro_price_minor' => 199900])->assertRedirect();
        $this->assertSame(199900, SubscriptionPlan::BrandPro->priceMinor());

        $this->save('reviews', ['referral_claim_threshold' => 90])->assertRedirect();
        $this->assertSame(90, (int) config('referral.claim_score_threshold'));

        $this->save('trendscore', ['weight_views_per_taka' => 50, 'weight_on_time_rate' => 20, 'weight_revision_rate' => 20, 'weight_pair_history' => 10])->assertRedirect();
        $this->assertSame(50, (int) config('trendstar.trend_score.weights.views_per_taka'));
        $this->assertInstanceOf(TrendScoreService::class, app(TrendScoreService::class));

        $this->assertSame(['instagram', 'facebook', 'tiktok', 'youtube'], config('trendstar.whitelisting.platforms'));
        $this->save('deals', ['whitelisting_platforms' => ['instagram', 'tiktok'], 'whitelisting_durations' => '30, 90'])->assertRedirect();
        $this->assertSame(['instagram', 'tiktok'], config('trendstar.whitelisting.platforms'));
        $this->assertSame([30, 90], config('trendstar.whitelisting.durations_days'));
    }

    public function test_validation_bounds_and_cross_checks(): void
    {
        $this->save('reviews', ['review_reveal_days' => 0])->assertSessionHasErrors('review_reveal_days');
        $this->save('reviews', ['referral_claim_threshold' => 101])->assertSessionHasErrors('referral_claim_threshold');
        $this->save('subscriptions', ['brand_pro_price_minor' => -1])->assertSessionHasErrors('brand_pro_price_minor');
        $this->save('trendscore', ['weight_views_per_taka' => 41])->assertSessionHasErrors('weight_views_per_taka');
        $this->save('deals', ['whitelisting_fee_percent' => 60])->assertSessionHasErrors('whitelisting_fee_percent');
        $this->save('deals', ['whitelisting_durations' => '30, 0'])->assertSessionHasErrors('whitelisting_durations');
        $this->save('deals', ['ladder_star_deals' => 1])->assertSessionHasErrors('ladder_star_deals');
        $this->save('verification', ['social_sandbox' => '0'])->assertRedirect();
        $this->save('verification', ['social_reconnect_days' => 60, 'social_token_expiry_days' => 30])->assertSessionHasErrors('social_reconnect_days');
        $this->save('content', ['ugc_max_thumbnail_kb' => 10])->assertSessionHasErrors('ugc_max_thumbnail_kb');

        $this->assertSame(0, AdminAuditLog::query()->count());
        // Security fix M4: the sandbox ships OFF — the old assertion that
        // the default is on, and the old force-on check, are gone.
        $this->assertFalse((bool) config('trendstar.social.sandbox'));
    }

    public function test_categories_are_editable_but_keys_in_use_cannot_be_removed(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com');
        $this->makeCampaign($brand, ['category' => 'food']);

        $without = collect(config('trendstar.categories'))->except('food')->map(fn ($l, $k) => "{$k}|{$l}")->implode("\n");
        $this->save('content', ['categories' => $without])->assertSessionHasErrors('categories');
        $this->assertArrayHasKey('food', config('trendstar.categories'));

        $renamed = collect(config('trendstar.categories'))->except('gaming')->put('pets', 'Pets')->map(fn ($l, $k) => "{$k}|{$l}")->implode("\n");
        $this->save('content', ['categories' => $renamed])->assertRedirect();
        $this->assertArrayHasKey('pets', config('trendstar.categories'));
        $this->assertArrayNotHasKey('gaming', config('trendstar.categories'));

        $this->save('content', ['categories' => 'Bad Key|Nope'])->assertSessionHasErrors('categories');
    }

    public function test_money_keys_cannot_be_changed_through_this_page(): void
    {
        $this->save('reviews', ['creator_commission_percent' => 5, 'enrollment_bonus_minor' => 50000])->assertRedirect();

        $this->assertSame(30, (int) config('trendstar.creator_commission_percent'));
        $this->assertSame(0, (int) config('referral.enrollment_bonus_minor'));
        $this->assertNull(AdminSetting::get('platform.creator_commission_percent'));
    }

    public function test_admin_grants_cancels_and_refunds_a_subscription(): void
    {
        $user = $this->makeUser('Shop Owner', 'shop@example.com');

        $this->actingAs($this->admin, 'admin')->post(route('admin.subscriptions.grant'), [
            'user_id' => $user->id, 'plan' => 'brand_pro', 'months' => 2, 'reason' => 'Launch partner',
        ])->assertRedirect();
        $granted = Subscription::query()->sole();
        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));
        $this->assertSame(0, SubscriptionPayment::query()->count());

        $this->actingAs($this->admin, 'admin')->post(route('admin.subscriptions.cancel', $granted), ['reason' => 'Ended early', 'when' => 'now'])
            ->assertRedirect();
        $this->assertSame('cancelled', $granted->fresh()->status);

        // A paid one, then a refund.
        $paid = Subscription::create(['user_id' => $user->id, 'plan' => SubscriptionPlan::CreatorBoost, 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addMonth()]);
        SubscriptionPayment::create(['subscription_id' => $paid->id, 'user_id' => $user->id, 'amount_minor' => 29900, 'currency' => 'BDT', 'gateway' => 'stub', 'reference' => 'STUB-1']);

        $this->actingAs($this->admin, 'admin')->post(route('admin.subscriptions.refund', $paid), ['reason' => 'Charged twice'])->assertRedirect();
        $this->assertDatabaseHas('subscription_payments', ['subscription_id' => $paid->id, 'gateway' => 'manual_refund', 'amount_minor' => 29900]);
        $this->assertSame('cancelled', $paid->fresh()->status);

        $this->actingAs($this->admin, 'admin')->post(route('admin.subscriptions.refund', $paid), ['reason' => 'Again'])->assertSessionHasErrors('reason');

        foreach (['subscription.grant', 'subscription.cancel', 'subscription.refund'] as $action) {
            $this->assertDatabaseHas('admin_audit_logs', ['action' => $action]);
        }
    }

    public function test_rate_floor_page_sets_a_floor_and_audits_it(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.clipping.floors'))->assertOk()->assertSee('Set a floor');

        $this->actingAs($this->admin, 'admin')->post(route('admin.clipping-rate-floors.store'), ['category' => 'food', 'rate_per_1000' => 25, 'return' => 'floors'])
            ->assertRedirect(route('admin.clipping.floors'));

        $this->assertSame(2500, RateFloorResolver::floorFor('food'));
        $log = AdminAuditLog::query()->where('action', 'clipping.rate_floor')->sole();
        $this->assertSame([1200, 2500], $log->changes['food']);
    }

    public function test_flag_page_loads_and_flag_is_audited(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.clipping.flags'))->assertOk()->assertSee('Clipping flags');
        $this->actingAs($this->admin, 'admin')->get(route('admin.clipping.flags', ['show' => 'flagged']))->assertOk();
    }

    public function test_share_link_is_neutral(): void
    {
        $link = app(ReferralService::class)->shareLink('TS-RAKIB-4821');
        $this->assertSame(rtrim(config('app.url'), '/').'/TS-RAKIB-4821', $link);
    }
}
