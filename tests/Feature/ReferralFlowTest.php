<?php

namespace Tests\Feature;

use App\Domain\Referral\ClaimService;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Referral\SourceAttributionService;
use App\Http\Middleware\EnsureSourceAnswered;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\EnrollmentBonus;
use App\Models\ReferralLedger;
use App\Models\ReferralPayout;
use App\Models\SourceAttribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class ReferralFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('referral.my-code')) {
            // In production web.php requires this file inside the web
            // middleware group; mirror that here so session/CSRF work.
            Route::middleware('web')->group(base_path('routes/referral.php'));
            // Routes are registered after boot here (in production
            // web.php requires this file), so refresh the name look-ups
            // the framework normally rebuilds when matching a request.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }
    }

    private function ledger(): ReferralLedgerService
    {
        return app(ReferralLedgerService::class);
    }

    private function makeBrand(?User $referrer = null): array
    {
        $owner = User::factory()->create(['name' => 'Brand Owner']);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();

        if ($referrer !== null) {
            $this->ledger()->bindFirstReferrer($brand->refresh(), $referrer);
        }

        return [$owner, $brand->refresh()];
    }

    private function makeDeal(User $brandOwner, User $creator, int $amountMinor = 1_000_000, ?string $reference = null): Deal
    {
        static $counter = 0;
        $counter++;

        $deal = Deal::create([
            'reference' => $reference ?? 'TS-'.str_pad((string) $counter, 5, '0', STR_PAD_LEFT),
            'brand_user_id' => $brandOwner->id,
            'creator_user_id' => $creator->id,
            'title' => 'Test deal',
            'amount_minor' => $amountMinor,
            'currency' => 'BDT',
            'status' => 'awaiting_escrow',
        ]);

        $this->ledger()->snapshotPartners($deal);

        return $deal;
    }

    private function completeDeal(Deal $deal): ?ReferralLedger
    {
        $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();

        return $this->ledger()->recordCompletedDeal($deal->refresh());
    }

    public function test_ledger_row_is_written_when_a_deal_completes(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $holder = User::factory()->create(['name' => 'Karim Hasan', 'phone' => '+8801812345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $holder, Admin::create([
            'name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret',
        ]));
        $creator = User::factory()->create();

        $ledger = $this->completeDeal($this->makeDeal($owner, $creator));

        $this->assertNotNull($ledger);
        $this->assertSame(1, $ledger->deal_number);
        $this->assertSame(1_000_000, (int) $ledger->amount_minor);
        $this->assertSame(1000, $ledger->first_bps);
        $this->assertSame(1000, $ledger->position_bps);
        $this->assertSame(100_000, $ledger->first_minor);
        $this->assertSame(100_000, $ledger->position_minor);
        $this->assertSame(200_000, $ledger->total_minor);
        $this->assertSame(0, $ledger->platform_retained_minor);
        // Legacy columns mirror deal number / total allocated rate.
        $this->assertSame(1, $ledger->decay_deal_no);
        $this->assertSame(2000, $ledger->decaying_rate_bps);
        $this->assertSame(ReferralLedger::STATUS_PENDING, $ledger->status);

        // Deal 2: first tier drops to 1% flat, position stays 10%, and
        // the unallocated 9% of the cap stays with the platform.
        $second = $this->completeDeal($this->makeDeal($owner, $creator));
        $this->assertSame(2, $second->deal_number);
        $this->assertSame(100, $second->first_bps);
        $this->assertSame(1000, $second->position_bps);
        $this->assertSame(10_000, $second->first_minor);
        $this->assertSame(100_000, $second->position_minor);
        $this->assertSame(110_000, $second->total_minor);
        $this->assertSame(90_000, $second->platform_retained_minor);
        $this->assertSame(1100, $second->decaying_rate_bps);
    }

    /**
     * Unified status vocabulary (Batch 2, referral cleanup): BOTH ledger
     * writers — the Lane G domain service on deal completion and the Lane D
     * admin snapshot service — store 'pending' for an unpaid row, and the
     * monthly-payout reader picks both rows up. The old Lane G word
     * 'finalised' must not appear as a status anywhere.
     */
    public function test_ledger_status_vocabulary_is_unified_pending_for_unpaid(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $holder = User::factory()->create(['name' => 'Karim Hasan', 'phone' => '+8801812345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $admin = Admin::create([
            'name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret',
        ]);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $holder, $admin);
        $creator = User::factory()->create();

        // Writer 1: Lane G domain service, on deal completion (deal 1).
        $domainRow = $this->completeDeal($this->makeDeal($owner, $creator));
        $this->assertSame(ReferralLedger::STATUS_PENDING, $domainRow->status);

        // Writer 2: Lane D admin service snapshot (deal 2).
        $adminRow = app(\App\Services\Admin\ReferralLedgerService::class)
            ->snapshotForDeal($this->makeDeal($owner, $creator), $first->id, $holder->id, 2);
        $this->assertSame(ReferralLedger::STATUS_PENDING, $adminRow->status);

        // No row anywhere still carries the old Lane G status word.
        $this->assertSame(0, ReferralLedger::query()->where('status', 'finalised')->count());
        $this->assertSame(2, ReferralLedger::query()->where('status', ReferralLedger::STATUS_PENDING)->count());

        // Batch 2 (#13): the referral payout hold (config/referral.php
        // payout_hold_days, 7) keeps freshly finalised rows out of the
        // payout, so backdate both rows past the hold before aggregating
        // (same pattern as test_monthly_payout_aggregate_and_mark_paid).
        $domainRow->forceFill(['finalised_at' => now()->subDays(8)])->save();
        $adminRow->forceFill(['finalised_at' => now()->subDays(8)])->save();

        // Admin snapshot parity: the admin writer records the same WS-6
        // fields as the domain writer for deal 2 (1% + 10%).
        $this->assertSame(2, $adminRow->deal_number);
        $this->assertSame(1_000_000, (int) $adminRow->amount_minor);
        $this->assertSame(100, $adminRow->first_bps);
        $this->assertSame(1000, $adminRow->position_bps);
        $this->assertSame(10_000, $adminRow->first_minor);
        $this->assertSame(100_000, $adminRow->position_minor);
        $this->assertSame(110_000, $adminRow->total_minor);
        $this->assertSame(90_000, $adminRow->platform_retained_minor);
        $this->assertSame(2, $adminRow->decay_deal_no);
        $this->assertSame(1100, $adminRow->decaying_rate_bps);

        // Reader: the monthly-payout aggregation sees both pending rows
        // (deal 1: 100,000 + 100,000; deal 2: 10,000 + 100,000).
        // Period is taken from the backdated timestamp, as in the sibling.
        $payouts = $this->ledger()->aggregateMonthlyPayouts($domainRow->fresh()->finalised_at->format('Y-m'));
        $this->assertCount(2, $payouts);
        $this->assertSame(110_000, (int) $payouts->firstWhere('user_id', $first->id)->total_minor);
        $this->assertSame(200_000, (int) $payouts->firstWhere('user_id', $holder->id)->total_minor);
    }

    public function test_partner_change_never_resets_the_first_deal_rate(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $holder = User::factory()->create(['name' => 'Karim Hasan', 'phone' => '+8801812345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $holder, $admin);
        $creator = User::factory()->create();

        // Seven completed deals under the original partner.
        for ($i = 0; $i < 7; $i++) {
            $this->completeDeal($this->makeDeal($owner, $creator));
        }

        // Partner changes. The brand is now on deal 8: the first tier is
        // on its 1% flat rate and the new holder gets the flat 10%.
        $newHolder = User::factory()->create(['name' => 'Tanvir Ahmed', 'phone' => '+8801912345678']);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $newHolder, $admin);

        $ledger = $this->completeDeal($this->makeDeal($owner, $creator));

        $this->assertSame(8, $ledger->deal_number);
        $this->assertSame(100, $ledger->first_bps); // 1% flat, never reset to 10%
        $this->assertSame(1000, $ledger->position_bps); // flat 10% for the new holder
        $this->assertSame(10_000, $ledger->first_minor);
        $this->assertSame(100_000, $ledger->position_minor);
        $this->assertSame(110_000, $ledger->total_minor);
        $this->assertSame(90_000, $ledger->platform_retained_minor);
        $this->assertSame($newHolder->id, (int) $ledger->position_holder_user_id);
    }

    public function test_completing_the_same_deal_twice_writes_one_ledger_row(): void
    {
        [$owner, $brand] = $this->makeBrand();
        $creator = User::factory()->create();
        $deal = $this->makeDeal($owner, $creator);

        $first = $this->completeDeal($deal);
        $second = $this->ledger()->recordCompletedDeal($deal->refresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ReferralLedger::query()->where('deal_id', $deal->id)->count());
        // No tiers: nothing allocated, the whole 20% cap is retained,
        // and the legacy total-rate column is 0 (not null).
        $this->assertSame(0, $first->total_minor);
        $this->assertSame(200_000, $first->platform_retained_minor);
        $this->assertSame(0, $first->decaying_rate_bps);
    }

    public function test_one_person_cannot_hold_both_places_for_the_same_brand(): void
    {
        $person = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        [$owner, $brand] = $this->makeBrand($person);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        // Binding the same person again (as the other tier) is blocked.
        $this->assertFalse($this->ledger()->bindFirstReferrer($brand->refresh(), $person));

        $this->expectException(InvalidArgumentException::class);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $person, $admin);
    }

    public function test_same_person_in_both_tiers_is_paid_the_first_tier_only(): void
    {
        $person = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        [$owner, $brand] = $this->makeBrand($person);

        // Legacy/manual data: the same user also sits in the position
        // tier. The position share must stay unallocated platform profit.
        $brand->forceFill(['current_position_holder_user_id' => $person->id])->save();
        $creator = User::factory()->create();

        $ledger = $this->completeDeal($this->makeDeal($owner, $creator));

        $this->assertSame(100_000, $ledger->first_minor);
        $this->assertSame(0, $ledger->position_bps);
        $this->assertSame(0, $ledger->position_minor);
        $this->assertSame(100_000, $ledger->total_minor);
        $this->assertSame(100_000, $ledger->platform_retained_minor);
    }

    public function test_claim_verify_activates_the_first_referrer(): void
    {
        [$owner, $brand] = $this->makeBrand();
        $claimant = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        // The brand owner said at signup: a friend, Rahim Uddin, +8801712345678.
        app(SourceAttributionService::class)->record($owner, 'signup', [
            'source' => 'friend',
            'friend_name' => 'Rahim Uddin',
            'friend_phone' => '01712345678',
        ]);

        $claim = app(ClaimService::class)->submit($brand, $claimant, [
            'claimant_name' => 'Rahim Uddin',
            'claimant_phone' => '01712345678',
        ]);

        $verified = app(ClaimService::class)->verify($claim, $admin);

        $this->assertSame('verified', $verified->status);
        $this->assertSame(100, $verified->score);
        $this->assertSame($claimant->id, (int) $brand->refresh()->current_first_referrer_user_id);
    }

    public function test_enrolment_bonus_is_folded_into_the_first_deal_and_never_separately_payable(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $creator = User::factory()->create();

        $this->completeDeal($this->makeDeal($owner, $creator));

        $bonus = EnrollmentBonus::query()->where('brand_profile_id', $brand->id)->first();

        $this->assertNotNull($bonus);
        // WS-6: folded into the first deal's 10% — exactly 0 separately.
        $this->assertSame(0, (int) config('referral.enrollment_bonus_minor'));
        $this->assertSame(0, $bonus->amount_minor);
        $this->assertSame('pending', $bonus->status);
        $this->assertFalse($bonus->isPayable());
        $this->assertSame($first->id, (int) $bonus->referrer_user_id);
    }

    public function test_monthly_payout_aggregate_and_mark_paid(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $holder = User::factory()->create(['name' => 'Karim Hasan', 'phone' => '+8801812345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $holder, $admin);
        $creator = User::factory()->create();

        $ledger = $this->completeDeal($this->makeDeal($owner, $creator));
        $this->assertNotNull($ledger);
        $second = $this->completeDeal($this->makeDeal($owner, $creator));
        $this->assertNotNull($second);

        // Batch 2 (#13): the referral payout hold (config/referral.php
        // payout_hold_days, 7) keeps freshly finalised rows out of the
        // payout, so backdate past the hold before aggregating.
        $ledger->forceFill(['finalised_at' => now()->subDays(8)])->save();
        $second->forceFill(['finalised_at' => now()->subDays(8)])->save();

        $period = $ledger->fresh()->finalised_at->format('Y-m');
        $payouts = $this->ledger()->aggregateMonthlyPayouts($period);

        // Deal 1 (100,000 + 100,000) and deal 2 (10,000 + 100,000).
        $this->assertCount(2, $payouts);
        $this->assertSame(110_000, (int) $payouts->firstWhere('user_id', $first->id)->total_minor);
        $this->assertSame(200_000, (int) $payouts->firstWhere('user_id', $holder->id)->total_minor);

        $paid = $this->ledger()->markPayoutPaid(
            ReferralPayout::query()->where('user_id', $first->id)->first(),
            'bKash',
            'TXN-123',
            $admin,
        );

        $this->assertSame('paid', $paid->status);
        $this->assertSame('bKash', $paid->payout_channel);
        $this->assertSame('TXN-123', $paid->external_reference);
        $this->assertNotNull($paid->paid_at);
    }

    public function test_source_gates_answer_once_and_middleware_blocks_until_answered(): void
    {
        $user = User::factory()->create();
        $service = app(SourceAttributionService::class);

        $this->assertTrue($service->needsAnswer($user, 'first_deal'));

        $service->record($user, 'first_deal', ['source' => 'facebook']);

        $this->assertFalse($service->needsAnswer($user, 'first_deal'));
        $this->assertSame(1, SourceAttribution::query()->where('user_id', $user->id)->count());

        // A second answer for the same gate is ignored, not stored twice.
        $service->record($user, 'first_deal', ['source' => 'google']);
        $this->assertSame(1, SourceAttribution::query()->where('user_id', $user->id)->count());

        // The middleware redirects an unanswered user to the form.
        Route::get('/_gate-test', fn () => response('ok'))
            ->middleware(EnsureSourceAnswered::class.':deal_close');

        $blocked = $this->actingAs($user)->get('/_gate-test');
        $blocked->assertRedirect();
        $this->assertStringContainsString(
            'where-did-you-hear?context=deal_close',
            (string) $blocked->headers->get('Location'),
        );

        $service->record($user, 'deal_close', ['source' => 'other']);
        $this->actingAs($user)->get('/_gate-test')->assertOk();
    }
}
