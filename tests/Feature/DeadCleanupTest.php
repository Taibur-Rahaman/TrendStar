<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Payments\EscrowService;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Admin;
use App\Models\AdminSetting;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\EscrowHold;
use App\Models\PayoutMethod;
use App\Models\ReferralLedger;
use App\Models\Review;
use App\Models\User;
use App\Services\Admin\CommissionSettings;
use Database\Seeders\TrendstarSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Batch 2 lane W2 — dead admin code/config cleanup (admin QA #13, #33,
 * #48, #50, #76). One test per behaviour, grouped by audit row.
 */
class DeadCleanupTest extends TestCase
{
    use RefreshDatabase, CreatesLaneDFixtures;

    // ------------------------------------------------------------ #13: referral payout hold

    public function test_monthly_aggregation_skips_rows_inside_the_referral_payout_hold(): void
    {
        $first = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        [$owner, $brand] = $this->makeReferralBrand($first);
        $creator = User::factory()->create();

        $ledger = $this->completeReferralDeal($owner, $creator, $brand);
        $this->assertNotNull($ledger);

        // Finalised just now: inside the 7-day hold, so nothing is payable yet.
        $this->assertCount(0, $this->ledgerService()->aggregateMonthlyPayouts(now()->format('Y-m')));

        // Exactly at the hold boundary (7 days old) the row becomes payable.
        $ledger->forceFill(['finalised_at' => now()->subDays(7)])->save();
        $payouts = $this->ledgerService()->aggregateMonthlyPayouts(
            $ledger->fresh()->finalised_at->format('Y-m')
        );

        $this->assertCount(1, $payouts);
        $this->assertSame($first->id, (int) $payouts->first()->user_id);
        $this->assertGreaterThan(0, (int) $payouts->first()->total_minor);
    }

    // ------------------------------------------------------------ #33: dead seeded AdminSetting keys

    public function test_settings_seeder_no_longer_seeds_dead_money_keys(): void
    {
        $this->seed(TrendstarSettingsSeeder::class);

        $deadKeys = [
            'commission.creator_bps',
            'cashback.bps',
            'cashback.from_deal_no',
            'referral.cap_bps',
            'referral.decay_start_bps',
            'referral.decay_step_bps',
            'referral.decay_floor_bps',
            'payout.hold_days',
            'draft.review_hours',
            'draft.auto_approve_hours',
            'bio.recheck_days',
            'bio.code_ttl_minutes',
            'bio.max_checks',
        ];

        $this->assertSame(0, AdminSetting::query()->whereIn('key', $deadKeys)->count());

        // Plans still seed, and the two live editable keys are untouched.
        $this->assertDatabaseHas('subscription_plans', ['code' => 'brand_pro', 'price_minor' => 149900]);
        $this->assertDatabaseHas('subscription_plans', ['code' => 'creator_boost', 'price_minor' => 29900]);
        $this->assertSame(['admin_contact_email', 'verification_note'], CommissionSettings::EDITABLE_KEYS);
    }

    // ------------------------------------------------------------ #50: legacy review-remove route

    public function test_legacy_review_remove_route_is_gone_and_destroy_still_works(): void
    {
        $this->assertFalse(Route::has('admin.reviews.remove'));
        $this->assertFalse(class_exists(\App\Http\Controllers\Admin\ReviewController::class));

        $review = $this->makeReview();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post("/admin/reviews/{$review->id}/remove")
            ->assertNotFound();

        // The working destroy path still removes + recalculates the rating.
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.reviews.destroy', $review))
            ->assertRedirect(route('admin.reviews.index'));

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'is_removed_by_admin' => true,
            'is_visible' => false,
        ]);
    }

    // ------------------------------------------------------------ #48: identity-block enforcement

    public function test_funding_is_blocked_when_brand_and_creator_share_a_phone(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $brandUser->forceFill(['phone' => '01712345678'])->save();
        $creatorUser->forceFill(['phone' => '+8801712345678'])->save();

        $deal = $this->makeDeal($brandUser, $creatorUser);

        try {
            app(EscrowService::class)->fund($deal);
            $this->fail('Funding a self-deal should throw.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same phone', $e->getMessage());
        }

        $this->assertSame('awaiting_escrow', $deal->fresh()->status);
        $this->assertSame(0, EscrowHold::where('deal_id', $deal->id)->count());
    }

    public function test_funding_is_blocked_when_both_sides_share_a_payout_account(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $brandUser->forceFill(['phone' => '01711111111'])->save();
        $creatorUser->forceFill(['phone' => '01822222222'])->save();

        $hash = PayoutMethod::hashRef('01712345678');
        PayoutMethod::create(['user_id' => $brandUser->id, 'type' => 'bkash', 'account_ref' => '01712345678', 'account_ref_hash' => $hash]);
        PayoutMethod::create(['user_id' => $creatorUser->id, 'type' => 'bkash', 'account_ref' => '01712345678', 'account_ref_hash' => $hash]);

        $deal = $this->makeDeal($brandUser, $creatorUser);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/same payout account/');

        app(EscrowService::class)->fund($deal);
    }

    public function test_funding_still_works_when_identities_differ(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $brandUser->forceFill(['phone' => '01711111111'])->save();
        $creatorUser->forceFill(['phone' => '01822222222'])->save();

        $deal = app(EscrowService::class)->fund($this->makeDeal($brandUser, $creatorUser));

        $this->assertSame('funded', $deal->status);
        $this->assertNotNull($deal->funded_at);
    }

    public function test_clipping_funding_is_blocked_for_a_self_deal(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        // Same number in two formats (users.phone is unique, so the raw
        // strings must differ while normalising to the same number).
        $brandUser->forceFill(['phone' => '01712345678'])->save();
        $creatorUser->forceFill(['phone' => '+8801712345678'])->save();

        $deal = $this->makeDeal($brandUser, $creatorUser);

        $this->expectException(InvalidArgumentException::class);

        app(ClippingDealService::class)->fund($deal);
    }

    // ------------------------------------------------------------ #76: is_super flag

    public function test_make_admin_super_option_and_manage_admins_gate(): void
    {
        $this->artisan('trendstar:make-admin', ['email' => 'super@trendstar.test', '--name' => 'Super', '--super' => true])
            ->expectsQuestion('Password (min 12 characters)', 'correct-horse-battery')
            ->assertExitCode(0);

        $super = Admin::where('email', 'super@trendstar.test')->firstOrFail();
        $this->assertTrue($super->is_super);
        $this->assertTrue($super->isSuperAdmin());
        $this->assertTrue(Gate::forUser($super)->allows('manage-admins'));

        $regular = $this->makeAdmin(['email' => 'plain-ops@trendstar.test'])->refresh();
        $this->assertFalse($regular->is_super);
        $this->assertFalse($regular->isSuperAdmin());
        $this->assertFalse(Gate::forUser($regular)->allows('manage-admins'));
        $this->assertTrue(Gate::forUser($regular)->denies('manage-admins'));
    }

    public function test_make_admin_without_super_creates_a_regular_admin(): void
    {
        $this->artisan('trendstar:make-admin', ['email' => 'plain@trendstar.test', '--name' => 'Plain'])
            ->expectsQuestion('Password (min 12 characters)', 'correct-horse-battery')
            ->assertExitCode(0);

        $this->assertFalse(Admin::where('email', 'plain@trendstar.test')->firstOrFail()->is_super);
    }

    // ------------------------------------------------------------ helpers

    private function ledgerService(): ReferralLedgerService
    {
        return app(ReferralLedgerService::class);
    }

    /** @return array{0: User, 1: BrandProfile} */
    private function makeReferralBrand(User $referrer): array
    {
        [$owner, $brand] = $this->makeBrand();
        $this->ledgerService()->bindFirstReferrer($brand->refresh(), $referrer);

        return [$owner, $brand->refresh()];
    }

    private function completeReferralDeal(User $owner, User $creator, BrandProfile $brand): ?ReferralLedger
    {
        $deal = $this->makeDeal($owner, $creator);
        $this->ledgerService()->snapshotPartners($deal);

        $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();

        return $this->ledgerService()->recordCompletedDeal($deal->refresh());
    }

    private function makeReview(): Review
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $creator->forceFill(['rating' => 5.0])->save();

        return Review::create([
            'deal_id' => $deal->id,
            'reviewer_user_id' => $brandUser->id,
            'reviewee_user_id' => $creatorUser->id,
            'reviewer_role' => 'brand',
            'rating' => 5,
            'body' => 'Great work.',
            'is_visible' => true,
            'visible_at' => now(),
        ]);
    }
}
