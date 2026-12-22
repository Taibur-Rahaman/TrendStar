<?php

namespace Tests\Feature;

use App\Domain\LaneI\ChallengeService;
use App\Domain\LaneI\LiveAffiliateService;
use App\Domain\LaneI\LiveSessionService;
use App\Domain\Referral\ClaimService;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Ugc\UgcPurchaseService;
use App\Domain\Whitelisting\WhitelistingService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\LiveAffiliateSale;
use App\Models\ReferralPayout;
use App\Models\UgcLicense;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Services\Disputes\DisputeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Double-submit / state-transition idempotency sweep: a second identical
 * request must not duplicate money or state effects.
 */
class IdempotencySweepTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Ops', 'email' => 'ops-'.uniqid().'@trendstar.test',
            'password' => 'a-long-admin-secret',
        ]);
    }

    public function test_second_dispute_refund_does_not_credit_the_brand_twice(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $admin = $this->admin();
        $service = app(DisputeService::class);

        $first = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brand->id,
            'reason' => 'quality', 'description' => 'Poor quality.', 'status' => 'open',
        ]);
        $second = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $creator->id,
            'reason' => 'quality', 'description' => 'Also disputing.', 'status' => 'open',
        ]);

        $service->resolve($first, $admin, 'resolved_refund', 'Full refund.');
        $balanceAfterFirst = WalletLedgerEntry::balanceFor($brand->id);

        try {
            $service->resolve($second->fresh(), $admin, 'resolved_refund', 'Full refund again.');
            $this->fail('Second refund on already-refunded escrow must be refused.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame($balanceAfterFirst, WalletLedgerEntry::balanceFor($brand->id));
        $this->assertSame(1, WalletLedgerEntry::query()
            ->where('user_id', $brand->id)->where('deal_id', $deal->id)
            ->where('kind', 'refund')->count());
    }

    public function test_same_person_cannot_stack_a_second_open_dispute_on_one_deal(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $service = app(DisputeService::class);

        $service->open($deal->fresh(), $brand, 'quality', 'Poor quality.');

        $this->expectException(InvalidArgumentException::class);
        $service->open($deal->fresh(), $brand, 'quality', 'Poor quality (double submit).');
    }

    public function test_resolved_dispute_cannot_be_moved_back_to_investigating(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $dispute = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brand->id,
            'reason' => 'quality', 'description' => 'Poor quality.', 'status' => 'open',
        ]);
        app(DisputeService::class)->resolve($dispute, $this->admin(), 'resolved_refund', 'Full refund.');
        $this->assertSame('resolved_refund', $dispute->fresh()->status);

        $this->actingAs($this->admin(), 'admin')
            ->patch(route('admin.disputes.update', $dispute), ['outcome' => 'investigating'])
            ->assertSessionHasErrors('outcome');

        $this->assertSame('resolved_refund', $dispute->fresh()->status);
    }

    public function test_referral_aggregate_does_not_resurrect_a_paid_payout(): void
    {
        $referrer = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $owner = User::factory()->create(['name' => 'Brand Owner']);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();
        $ledger = app(ReferralLedgerService::class);
        $ledger->bindFirstReferrer($brand->refresh(), $referrer);

        $creator = User::factory()->create();
        $deal = Deal::create([
            'reference' => 'TS-91001', 'brand_user_id' => $owner->id,
            'creator_user_id' => $creator->id, 'title' => 'Test deal',
            'amount_minor' => 1_000_000, 'currency' => 'BDT', 'status' => 'awaiting_escrow',
        ]);
        $ledger->snapshotPartners($deal);
        $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();
        $row = $ledger->recordCompletedDeal($deal->refresh());
        $this->assertNotNull($row);
        $row->forceFill(['finalised_at' => now()->subDays(8)])->save();

        $period = $row->fresh()->finalised_at->format('Y-m');
        $payout = $ledger->aggregateMonthlyPayouts($period)->firstWhere('user_id', $referrer->id);
        $this->assertNotNull($payout);

        $ledger->markPayoutPaid($payout, 'bKash', 'TXN-1', $this->admin());

        // Re-running the aggregate for the same period keeps it paid.
        $again = $ledger->aggregateMonthlyPayouts($period)->firstWhere('user_id', $referrer->id);
        $this->assertSame(ReferralPayout::STATUS_PAID, $again->fresh()->status);
        $this->assertSame('TXN-1', $again->fresh()->external_reference);

        // And marking it paid a second time is refused, not overwritten.
        try {
            $ledger->markPayoutPaid($again->fresh(), 'Nagad', 'TXN-2', $this->admin());
            $this->fail('Second mark-paid must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('TXN-1', $again->fresh()->external_reference);
        }
    }

    public function test_decided_referral_claim_cannot_be_redecided(): void
    {
        $claimant = User::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+8801712345678']);
        $owner = User::factory()->create(['name' => 'Brand Owner']);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();
        $claims = app(ClaimService::class);
        $admin = $this->admin();

        $claim = $claims->submit($brand->refresh(), $claimant, [
            'claimant_name' => 'Rahim Uddin', 'claimant_phone' => '01712345678',
        ]);
        $claims->reject($claim, $admin);
        $this->assertSame('rejected', $claim->fresh()->status);

        try {
            $claims->verify($claim->fresh(), $admin, true);
            $this->fail('Verifying a rejected claim must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('rejected', $claim->fresh()->status);
            $this->assertNull($brand->fresh()->current_first_referrer_user_id);
        }
    }

    public function test_ugc_repeat_buy_by_same_brand_is_refused(): void
    {
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code',
        ]);
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $other = User::create(['name' => 'Other', 'email' => 'o@example.com', 'password' => 'secret123A']);
        $listing = $creator->ugcListings()->create([
            'title' => 'Test video', 'description' => 'A ready-made food video.',
            'niche' => 'food', 'duration_seconds' => 30,
            'video_path' => 'ugc/videos/test.mp4', 'currency' => 'BDT',
            'nonexclusive_price_minor' => 100_000, 'exclusive_price_minor' => 250_000,
        ]);
        $service = app(UgcPurchaseService::class);

        $service->buy($listing, $brand, 'non_exclusive');

        try {
            $service->buy($listing->fresh(), $brand, 'non_exclusive');
            $this->fail('Repeat buy of the same licence must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, UgcLicense::query()->where('brand_user_id', $brand->id)->count());
            $this->assertSame(1, Deal::query()->where('brand_user_id', $brand->id)->count());
        }

        // A different brand can still buy the non-exclusive licence.
        $service->buy($listing->fresh(), $other, 'non_exclusive');
        $this->assertSame(2, UgcLicense::count());
    }

    public function test_whitelisting_reactivation_does_not_extend_expiry(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $deal = Deal::create([
            'reference' => 'TS-91002', 'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id, 'title' => 'Reel', 'amount_minor' => 500_000,
        ]);
        $service = new WhitelistingService;
        $license = $service->request($deal, 'tiktok', 30, false);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));
        $service->activate($license);
        $expiry = $license->fresh()->expires_at;

        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
        try {
            $service->activate($license->fresh());
            $this->fail('Re-activation must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertEquals($expiry, $license->fresh()->expires_at);
        }
    }

    public function test_live_sale_duplicate_order_reference_is_refused(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $sessions = new LiveSessionService;
        $session = $sessions->schedule($brand, $creator, [
            'title' => 'Winter blend launch live',
            'scheduled_at' => '2026-12-10 18:00:00',
            'products' => [['name' => 'Tea Set', 'price_minor' => 250_000]],
            'flat_fee_minor' => 500_000, 'affiliate_rate_percent' => 15,
            'promo_code' => 'WINTER10', 'takeover_instructions' => null,
        ]);
        $session = $sessions->start($sessions->markEscrowed($session));
        $sales = new LiveAffiliateService;

        $sales->recordSale($session, 100_000, 'ORDER-1');

        try {
            $sales->recordSale($session, 100_000, 'ORDER-1');
            $this->fail('Duplicate order reference must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, LiveAffiliateSale::count());
        }

        // A different order still records normally.
        $sales->recordSale($session, 100_000, 'ORDER-2');
        $this->assertSame(2, LiveAffiliateSale::count());
    }

    public function test_payout_method_double_submit_keeps_one_row_and_the_default(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);

        $payload = ['type' => 'bkash', 'account_ref' => '01712345678', 'is_default' => '1'];
        $this->actingAs($creator)->post("/deals/{$deal->id}/payout/method", $payload)->assertRedirect();
        $this->actingAs($creator)->post("/deals/{$deal->id}/payout/method", $payload)->assertRedirect();

        $methods = $creator->payoutMethods()->get();
        $this->assertCount(1, $methods);
        $this->assertTrue((bool) $methods->first()->is_default);
    }

    public function test_hired_application_cannot_be_shortlisted_or_rejected_back_to_life(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign);
        $this->hireDeal($application);
        $this->assertSame('hired', $application->fresh()->status);

        $this->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/shortlist")
            ->assertStatus(422);
        $this->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/reject")
            ->assertStatus(422);

        $this->assertSame('hired', $application->fresh()->status);
        $this->assertSame(1, Deal::query()->where('campaign_id', $campaign->id)->count());
    }

    public function test_revision_can_only_be_requested_on_a_submitted_draft(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $deliverable = $deal->deliverables()->first();
        $this->assertSame('approved', $deliverable->status);

        $this->actingAs($brand)
            ->post("/deals/{$deal->id}/deliverables/{$deliverable->id}/request-revision")
            ->assertStatus(422);

        $this->assertSame('approved', $deliverable->fresh()->status);
    }

    public function test_challenge_views_cannot_be_reported_after_judging(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $service = new ChallengeService;
        $pool = $service->createPool($brand, [
            'hashtag' => '#WinterGlow', 'theme' => 'Winter glow routine',
            'participant_limit' => 12, 'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7)->toDateTimeString(),
        ]);
        $entry = $service->submitEntry($pool, $creator, 'https://example.com/v1');
        $service->recordViews($entry, 5000);
        $service->judge($pool->fresh());
        $counted = $entry->fresh()->counted_views;

        try {
            $service->recordViews($entry->fresh(), 5000);
            $this->fail('View reports after judging must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame($counted, $entry->fresh()->counted_views);
        }
    }
}
