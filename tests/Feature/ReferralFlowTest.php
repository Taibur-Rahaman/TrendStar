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
        $this->assertSame(50_000, $ledger->first_minor);
        $this->assertSame(50_000, $ledger->position_minor);
        $this->assertSame(100_000, $ledger->total_minor);
        $this->assertSame(0, $ledger->platform_retained_minor);
        $this->assertSame(ReferralLedger::STATUS_PENDING, $ledger->status);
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

        // Reader: the monthly-payout aggregation sees both pending rows
        // (deal 1: 50,000 + 50,000; deal 2 at 900 bps: 45,000 + 45,000).
        // Period is taken from the backdated timestamp, as in the sibling.
        $payouts = $this->ledger()->aggregateMonthlyPayouts($domainRow->fresh()->finalised_at->format('Y-m'));
        $this->assertCount(2, $payouts);
        $this->assertSame(95_000, (int) $payouts->firstWhere('user_id', $first->id)->total_minor);
        $this->assertSame(95_000, (int) $payouts->firstWhere('user_id', $holder->id)->total_minor);
    }

    public function test_partner_change_never_resets_decay(): void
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

        // Partner changes. The brand is now on deal 8: decay 300 bps.
        $newHolder = User::factory()->create(['name' => 'Tanvir Ahmed', 'phone' => '+8801912345678']);
        $this->ledger()->reassignPositionHolder($brand->refresh(), $newHolder, $admin);

        $ledger = $this->completeDeal($this->makeDeal($owner, $creator));

        $this->assertSame(8, $ledger->deal_number);
        $this->assertSame(150, $ledger->first_bps); // half of the 300 bps decay rate
        $this->assertSame(850, $ledger->position_bps); // the rest of the 10% cap
        $this->assertSame(15_000, $ledger->first_minor);
        $this->assertSame(85_000, $ledger->position_minor);
        $this->assertSame(100_000, $ledger->total_minor);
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

    public function test_enrolment_bonus_row_is_recorded_with_amount_zero(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        [$owner, $brand] = $this->makeBrand($first);
        $creator = User::factory()->create();

        $this->completeDeal($this->makeDeal($owner, $creator));

        $bonus = EnrollmentBonus::query()->where('brand_profile_id', $brand->id)->first();

        $this->assertNotNull($bonus);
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

        // Batch 2 (#13): the referral payout hold (config/referral.php
        // payout_hold_days, 7) keeps freshly finalised rows out of the
        // payout, so backdate past the hold before aggregating.
        $ledger->forceFill(['finalised_at' => now()->subDays(8)])->save();

        $period = $ledger->fresh()->finalised_at->format('Y-m');
        $payouts = $this->ledger()->aggregateMonthlyPayouts($period);

        $this->assertCount(2, $payouts);
        $this->assertSame(50_000, (int) $payouts->firstWhere('user_id', $first->id)->total_minor);
        $this->assertSame(50_000, (int) $payouts->firstWhere('user_id', $holder->id)->total_minor);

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
