<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Deals\DraftService;
use App\Domain\LaneI\GiftingService;
use App\Domain\LaneI\LiveAffiliateService;
use App\Domain\LaneI\LiveSessionService;
use App\Domain\Referral\ClaimService;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Retainers\RetainerService;
use App\Domain\Whitelisting\WhitelistingService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\BioVerification;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\GiftShipment;
use App\Models\LiveAffiliateSale;
use App\Models\LiveSession;
use App\Models\ReferralClaim;
use App\Models\ReferralCodeUse;
use App\Models\Retainer;
use App\Models\RetainerBilling;
use App\Models\User;
use App\Models\WhitelistingLicense;
use App\Services\BioCode\BioVerificationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Remaining-locking sweep (concurrency-locking Flags 4+5). Same
 * stale-instance pattern as ConcurrencyLockingTest: SQLite has no row
 * locks, so each test hands the service a stale model instance (as a
 * simultaneous request would hold) after the database state has
 * already moved, and expects refusal / locked values — never a second
 * money/state effect or a lost update.
 */
class RemainingLockingTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Ops', 'email' => 'ops-'.uniqid().'@trendstar.test',
            'password' => 'a-long-admin-secret',
        ]);
    }

    private function brandProfile(User $owner): BrandProfile
    {
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();

        return $brand->refresh();
    }

    private function liveSession(User $brand, User $creator): LiveSession
    {
        $service = new LiveSessionService;
        $session = $service->schedule($brand, $creator, [
            'title' => 'Live sale',
            'scheduled_at' => now()->addDay(),
            'products' => [['name' => 'Tea Set', 'price_minor' => 100_000]],
            'flat_fee_minor' => 500_000,
            'affiliate_rate_percent' => 10,
        ]);

        return $service->start($service->markEscrowed($session));
    }

    public function test_clipping_post_link_refuses_a_stale_funded_deal_already_posted(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $campaign = $this->makeCampaign($brand, [
            'is_clipping' => true, 'clipping_rate_per_1000_minor' => 1200,
        ]);
        $service = app(ClippingDealService::class);
        $deal = $service->hire($campaign, $this->applyTo($creator, $campaign));
        $service->fund($deal->fresh());

        $stale = Deal::query()->findOrFail($deal->id);
        $stale->load('clippingDeal');

        $postedAt = CarbonImmutable::parse('2026-12-06 10:00:00');
        $clipping = $service->submitPostLink($deal->fresh(), 'https://www.youtube.com/watch?v=abc123XYZ', $postedAt);
        // Resolution still lands (outside the lock, stored inside it).
        $this->assertSame('youtube', $clipping->post_platform);
        $this->assertSame('abc123XYZ', $clipping->external_video_id);

        try {
            $service->submitPostLink($stale, 'https://www.youtube.com/watch?v=other999', $postedAt->addDays(2));
            $this->fail('A second post link must be refused.');
        } catch (InvalidArgumentException) {
            $fresh = $clipping->fresh();
            $this->assertSame('https://www.youtube.com/watch?v=abc123XYZ', $fresh->post_url);
            $this->assertSame($postedAt->toDateTimeString(), $fresh->view_window_start->toDateTimeString());
            $this->assertSame('abc123XYZ', $fresh->external_video_id);
        }
    }

    public function test_final_link_refuses_a_stale_approved_deal_no_longer_approved_but_repeat_stays_allowed(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $drafts = app(DraftService::class);

        // Sequential repeat on an approved deal stays allowed (last wins).
        $deal = $this->approvedDeal($brand, $creator);
        $drafts->submitFinalLink($deal->fresh(), 'https://www.youtube.com/watch?v=first');
        $drafts->submitFinalLink($deal->fresh(), 'https://www.youtube.com/watch?v=second');
        $this->assertSame(
            'https://www.youtube.com/watch?v=second',
            $deal->deliverables()->latest('id')->first()->final_url,
        );

        // A stale approved instance racing a refund must refuse.
        $brand2 = $this->makeUser('Brand Two', 'b2@example.com', Mode::Brand);
        $creator2 = $this->makeUser('Creator Two', 'c2@example.com');
        $deal2 = $this->approvedDeal($brand2, $creator2);
        $stale = Deal::query()->findOrFail($deal2->id);
        Deal::query()->whereKey($deal2->id)->update(['status' => 'refunded']);

        try {
            $drafts->submitFinalLink($stale, 'https://www.youtube.com/watch?v=late');
            $this->fail('A final link on a refunded deal must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertNull($deal2->deliverables()->latest('id')->first()->final_url);
        }
    }

    public function test_claim_verify_refuses_a_stale_pending_claim_already_rejected(): void
    {
        $owner = $this->makeUser('Owner', 'o@example.com', Mode::Brand);
        $brand = $this->brandProfile($owner);
        $claimant = $this->makeUser('Rahim Uddin', 'r@example.com');
        $claims = app(ClaimService::class);
        $claim = $claims->submit($brand, $claimant, ['claimant_name' => 'Rahim Uddin']);
        $stale = ReferralClaim::query()->findOrFail($claim->id);
        ReferralClaim::query()->whereKey($claim->id)->update(['status' => ReferralClaim::STATUS_REJECTED]);

        try {
            $claims->verify($stale, $this->admin(), true);
            $this->fail('Verifying a decided claim must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(ReferralClaim::STATUS_REJECTED, $claim->fresh()->status);
            $this->assertNull($brand->fresh()->current_first_referrer_user_id);
        }
    }

    public function test_claim_reject_refuses_a_stale_pending_claim_already_verified(): void
    {
        $owner = $this->makeUser('Owner', 'o@example.com', Mode::Brand);
        $brand = $this->brandProfile($owner);
        $claimant = $this->makeUser('Rahim Uddin', 'r@example.com');
        $claims = app(ClaimService::class);
        $claim = $claims->submit($brand, $claimant, ['claimant_name' => 'Rahim Uddin']);
        $stale = ReferralClaim::query()->findOrFail($claim->id);
        ReferralClaim::query()->whereKey($claim->id)->update(['status' => ReferralClaim::STATUS_VERIFIED]);

        try {
            $claims->reject($stale, $this->admin());
            $this->fail('Rejecting a decided claim must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(ReferralClaim::STATUS_VERIFIED, $claim->fresh()->status);
        }
    }

    public function test_bind_first_referrer_never_displaces_an_existing_first_referrer(): void
    {
        $owner = $this->makeUser('Owner', 'o@example.com', Mode::Brand);
        $brand = $this->brandProfile($owner);
        $first = $this->makeUser('First', 'f@example.com');
        $second = $this->makeUser('Second', 's@example.com');
        $ledger = app(ReferralLedgerService::class);

        $staleBrand = BrandProfile::query()->findOrFail($brand->id);
        $this->assertTrue($ledger->bindFirstReferrer($brand->fresh(), $first));

        // The stale instance still shows no first referrer.
        $this->assertFalse($ledger->bindFirstReferrer($staleBrand, $second));
        $this->assertSame($first->id, (int) $brand->fresh()->current_first_referrer_user_id);
        $this->assertSame(1, ReferralCodeUse::query()->where('brand_profile_id', $brand->id)->count());
    }

    public function test_whitelisting_activate_refuses_a_stale_requested_licence_already_active(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = Deal::create([
            'reference' => 'TS-92001', 'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id, 'title' => 'Reel',
            'amount_minor' => 1_000_000, 'status' => 'in_hold',
        ]);
        $service = new WhitelistingService;
        $license = $service->request($deal, 'instagram', 30, false);
        $stale = WhitelistingLicense::query()->findOrFail($license->id);
        $expiresAt = CarbonImmutable::parse('2027-01-05 10:00:00');
        WhitelistingLicense::query()->whereKey($license->id)->update([
            'status' => 'active',
            'activated_at' => $expiresAt->subDays(30),
            'expires_at' => $expiresAt,
        ]);

        try {
            $service->activate($stale, CarbonImmutable::parse('2026-12-20 10:00:00'));
            $this->fail('Re-activating a licence must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame($expiresAt->toDateTimeString(), $license->fresh()->expires_at->toDateTimeString());
        }
    }

    public function test_live_mark_escrowed_refuses_a_stale_scheduled_session_already_cancelled(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $service = new LiveSessionService;
        $session = $service->schedule($brand, $creator, [
            'title' => 'Live sale', 'scheduled_at' => now()->addDay(),
            'products' => [['name' => 'Tea Set']], 'flat_fee_minor' => 500_000,
        ]);
        $stale = LiveSession::query()->findOrFail($session->id);
        LiveSession::query()->whereKey($session->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        try {
            $service->markEscrowed($stale);
            $this->fail('Escrowing a cancelled session must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('cancelled', $session->fresh()->status);
            $this->assertSame('awaiting_escrow', $session->deal->fresh()->status);
        }
    }

    public function test_live_start_refuses_a_stale_escrowed_session_already_live(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $service = new LiveSessionService;
        $session = $service->schedule($brand, $creator, [
            'title' => 'Live sale', 'scheduled_at' => now()->addDay(),
            'products' => [['name' => 'Tea Set']], 'flat_fee_minor' => 500_000,
        ]);
        $session = $service->markEscrowed($session);
        $stale = LiveSession::query()->findOrFail($session->id);
        $startedAt = CarbonImmutable::parse('2026-12-06 10:00:00');
        LiveSession::query()->whereKey($session->id)->update(['status' => 'live', 'started_at' => $startedAt]);

        try {
            $service->start($stale);
            $this->fail('Starting a live session again must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame($startedAt->toDateTimeString(), $session->fresh()->started_at->toDateTimeString());
        }
    }

    public function test_live_complete_refuses_a_stale_live_session_already_completed(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $session = $this->liveSession($brand, $creator);
        $stale = LiveSession::query()->findOrFail($session->id);
        $service = new LiveSessionService;
        $service->completeWithReport($session->fresh(), 12000, 340, 27, 'Strong turnout.');
        $approvedAt = $session->deal->fresh()->approved_at;

        try {
            $service->completeWithReport($stale, 1, 1, 1, 'Overwrite attempt.');
            $this->fail('Completing a session twice must be refused.');
        } catch (InvalidArgumentException) {
            $fresh = $session->fresh();
            $this->assertSame(12000, $fresh->report_views);
            $this->assertSame('Strong turnout.', $fresh->report_notes);
            $this->assertSame($approvedAt->toDateTimeString(), $session->deal->fresh()->approved_at->toDateTimeString());
        }
    }

    public function test_live_cancel_refuses_a_stale_live_session_already_completed(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $session = $this->liveSession($brand, $creator);
        $stale = LiveSession::query()->findOrFail($session->id);
        (new LiveSessionService)->completeWithReport($session->fresh(), 100, 5, 2, 'Done.');

        try {
            (new LiveSessionService)->cancel($stale);
            $this->fail('Cancelling a completed session must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('completed', $session->fresh()->status);
            $this->assertSame('in_hold', $session->deal->fresh()->status);
        }
    }

    public function test_affiliate_sale_refuses_a_stale_live_session_already_cancelled(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $session = $this->liveSession($brand, $creator);
        $sales = new LiveAffiliateService;
        $sales->recordSale($session->fresh(), 100_000, 'ORDER-1');

        // Duplicate order on the same session is refused, as before.
        try {
            $sales->recordSale($session->fresh(), 100_000, 'ORDER-1');
            $this->fail('Recording the same order twice must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, LiveAffiliateSale::count());
        }

        $stale = LiveSession::query()->findOrFail($session->id);
        LiveSession::query()->whereKey($session->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        try {
            $sales->recordSale($stale, 100_000, 'ORDER-2');
            $this->fail('Recording a sale on a cancelled session must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, LiveAffiliateSale::count());
        }
    }

    public function test_retainer_bill_month_uses_the_locked_retainer_amount(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $service = new RetainerService;
        $retainer = $service->create($brand->id, $creator->id, 'food', 12, 500_000);
        $stale = Retainer::query()->findOrFail($retainer->id);
        Retainer::query()->whereKey($retainer->id)->update(['monthly_amount_minor' => 750_000]);

        $billing = $service->billMonth($stale, CarbonImmutable::parse('2026-12-06'));
        $this->assertSame(750_000, $billing->amount_minor);
        $this->assertSame(750_000, $billing->deal->amount_minor);

        $again = $service->billMonth($retainer->fresh(), CarbonImmutable::parse('2026-12-20'));
        $this->assertSame($billing->id, $again->id);
        $this->assertSame(1, RetainerBilling::count());
        $this->assertSame(1, Deal::query()->where('source', 'retainer_month')->count());
    }

    public function test_gifting_transition_refuses_a_stale_pending_shipment_already_shipped(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $service = new GiftingService;
        $shipment = $service->seed($brand, $creator, 'Night Serum 30ml');
        $stale = GiftShipment::query()->findOrFail($shipment->id);
        $shippedAt = CarbonImmutable::parse('2026-12-06 10:00:00');
        GiftShipment::query()->whereKey($shipment->id)->update(['status' => 'shipped', 'shipped_at' => $shippedAt]);

        try {
            $service->transition($stale, 'shipped');
            $this->fail('Replaying a transition must be refused.');
        } catch (InvalidArgumentException) {
            $fresh = $shipment->fresh();
            $this->assertSame('shipped', $fresh->status);
            $this->assertSame($shippedAt->toDateTimeString(), $fresh->shipped_at->toDateTimeString());
        }
    }

    public function test_bio_verify_preserves_the_locked_checked_via(): void
    {
        $creator = $this->makeUser('Creator', 'c@example.com');
        $profile = $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food', 'verification' => 'claimed',
        ]);
        $record = BioVerification::create([
            'creator_profile_id' => $profile->id, 'platform' => 'instagram',
            'handle' => '@creator', 'method' => 'bio_code',
            'code_hash' => 'test-hash', 'status' => 'pending',
            'badge' => 'claimed', 'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);
        $stale = BioVerification::query()->findOrFail($record->id);
        BioVerification::query()->whereKey($record->id)->update(['checked_via' => 'screenshot_manual']);

        $verified = (new BioVerificationService)->verifyManually($stale, $this->admin());

        $this->assertSame('verified', $verified->status);
        $this->assertSame('screenshot_manual', $verified->checked_via);
        $this->assertSame('bio_code', $profile->fresh()->verification);
    }
}
