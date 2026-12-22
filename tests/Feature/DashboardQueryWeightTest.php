<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\AdminSetting;
use App\Models\BrandProfile;
use App\Models\Payout;
use App\Services\Admin\CommissionSettings;
use App\Services\Admin\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Dashboard query-weight pass (WS-10 follow-up): the brand dashboard was
 * 33 DB queries per hit including boot. The figures must stay exactly
 * the same while the repeated work goes away: settings overrides load
 * in one query each at boot, wallet totals are one grouped payout query
 * plus one escrow sum (memoised per user instance for the app shell),
 * and only the current mode's list/profile are fetched.
 */
class DashboardQueryWeightTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function payout(int $userId, string $status, int $amountMinor): void
    {
        Payout::create([
            'user_id' => $userId,
            'amount_minor' => $amountMinor,
            'status' => $status,
            'hold_release_at' => now()->addDays(7),
        ]);
    }

    public function test_boot_settings_overrides_load_in_two_queries_and_still_apply(): void
    {
        AdminSetting::put('trendstar.payout_hold_days', 9);
        AdminSetting::put('referral_total_cap_bps', 15);
        AdminSetting::put('platform.review_reveal_days', 21);
        config(['trendstar.payout_hold_days' => 7, 'referral.cap_bps' => 2000, 'trendstar.review_reveal_days' => 14]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        CommissionSettings::applyOverrides();
        PlatformSettings::applyOverrides();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, count($queries), 'Boot settings overrides must stay at one query per settings service.');
        $this->assertSame(9, config('trendstar.payout_hold_days'));
        $this->assertSame(1500, config('referral.cap_bps'));
        $this->assertSame(21, config('trendstar.review_reveal_days'));
    }

    public function test_brand_dashboard_figures_unchanged_within_query_budget(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $profile = new BrandProfile(['company_name' => 'Acme Ltd', 'category' => 'beauty']);
        $profile->user()->associate($brand);
        $profile->save();
        $campaign = $this->makeCampaign($brand, ['title' => 'Open Campaign']);
        $this->applyTo($creator, $campaign);
        $this->fundedDeal($brand, $creator);
        $this->payout($brand->id, 'ready', 11100);
        $this->payout($brand->id, 'processing', 2200);
        $this->payout($brand->id, 'held', 3300);
        $this->payout($brand->id, 'paid', 4400);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Was 19 queries for this request before the pass (plus 11 at boot).
        $this->assertLessThanOrEqual(12, count($queries), 'Brand dashboard request query budget exceeded: '.count($queries));
        $this->assertStringContainsString('Live campaigns', $html);
        $this->assertStringContainsString('Applications to review', $html);
        $this->assertStringContainsString('Deals awaiting draft', $html);
        // Escrow stat card, wallet card and breakdown all show the funded deal.
        $this->assertStringContainsString('BDT 10,000', $html);
        // Ready = ready + processing; hold and paid keep their own figures.
        $this->assertStringContainsString('BDT 133', $html);
        $this->assertStringContainsString('BDT 33', $html);
        $this->assertStringContainsString('BDT 44', $html);
        $this->assertStringContainsString('Acme Ltd', $html);
        $this->assertStringContainsString('Open Campaign', $html);
    }

    public function test_creator_dashboard_figures_unchanged_within_query_budget(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand, ['title' => 'Open Campaign']);
        $this->applyTo($creator, $campaign);
        $this->fundedDeal($brand, $creator);
        $this->payout($creator->id, 'ready', 11100);
        $this->payout($creator->id, 'held', 3300);
        $this->payout($creator->id, 'paid', 4400);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Was 20 queries for this request before the pass (plus 11 at boot).
        $this->assertLessThanOrEqual(12, count($queries), 'Creator dashboard request query budget exceeded: '.count($queries));
        $this->assertStringContainsString('Applications waiting', $html);
        $this->assertStringContainsString('Deals in progress', $html);
        $this->assertStringContainsString('Drafts to send', $html);
        $this->assertStringContainsString('Payout in hold', $html);
        $this->assertStringContainsString('BDT 33', $html);
        $this->assertStringContainsString('BDT 111', $html);
        $this->assertStringContainsString('BDT 44', $html);
    }

    public function test_wallet_balance_summary_totals_by_status(): void
    {
        $user = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->payout($user->id, 'ready', 100);
        $this->payout($user->id, 'processing', 200);
        $this->payout($user->id, 'held', 300);
        $this->payout($user->id, 'paid', 400);
        $this->payout($user->id, 'cancelled', 500);

        $this->assertSame(
            ['ready' => 300, 'in_hold' => 300, 'paid' => 400, 'escrow_held' => 0],
            $user->walletBalanceSummary()
        );
    }
}
