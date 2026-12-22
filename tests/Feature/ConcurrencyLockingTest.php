<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Deals\DraftService;
use App\Domain\Deals\HireService;
use App\Domain\LaneI\ChallengeService;
use App\Domain\Payments\DealPayoutService;
use App\Domain\Payments\EscrowService;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Domain\Ugc\UgcPurchaseService;
use App\Enums\Mode;
use App\Enums\PayoutMethod;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\CampaignApplication;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\Payout;
use App\Models\ReferralPayout;
use App\Models\Subscription;
use App\Models\UgcLicense;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Services\Admin\DealAdminActions;
use App\Services\Admin\ReferralLedgerService as AdminReferralLedgerService;
use App\Services\Disputes\DisputeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Concurrency-locking sweep. SQLite has no row locks, so these tests pin
 * the structure that makes locking work on MariaDB: the governing row is
 * re-read inside the transaction. Each test hands the service a stale
 * model instance (as a simultaneous request would hold) after the
 * database state has already moved, and expects refusal based on the
 * locked re-read — never a second money/state effect.
 */
class ConcurrencyLockingTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Ops', 'email' => 'ops-'.uniqid().'@trendstar.test',
            'password' => 'a-long-admin-secret',
        ]);
    }

    public function test_hire_refuses_a_stale_application_already_hired_in_the_database(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $application = $this->applyTo($creator, $this->makeCampaign($brand));
        $stale = CampaignApplication::query()->findOrFail($application->id);
        CampaignApplication::query()->whereKey($application->id)->update(['status' => 'hired']);

        try {
            app(HireService::class)->hire($stale);
            $this->fail('Hiring an already-hired application must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Deal::count());
        }
    }

    public function test_clipping_hire_refuses_a_stale_application_already_hired(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $campaign = $this->makeCampaign($brand, [
            'is_clipping' => true, 'clipping_rate_per_1000_minor' => 1200,
        ]);
        $application = $this->applyTo($creator, $campaign);
        $staleCampaign = $campaign->fresh();
        $stale = CampaignApplication::query()->findOrFail($application->id);
        CampaignApplication::query()->whereKey($application->id)->update(['status' => 'hired']);

        try {
            app(ClippingDealService::class)->hire($staleCampaign, $stale);
            $this->fail('Clipping hire of an already-hired application must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Deal::count());
        }
    }

    public function test_escrow_fund_refuses_a_stale_unfunded_deal_already_funded(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'funded', 'funded_at' => now()]);

        try {
            app(EscrowService::class)->fund($stale);
            $this->fail('Funding an already-funded deal must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, $deal->escrowHolds()->count());
            $this->assertSame(0, WalletLedgerEntry::count());
        }
    }

    public function test_clipping_fund_refuses_a_stale_unfunded_deal_already_funded(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'funded', 'funded_at' => now()]);

        try {
            app(ClippingDealService::class)->fund($stale);
            $this->fail('Clipping funding an already-funded deal must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, $deal->escrowHolds()->count());
            $this->assertSame(0, WalletLedgerEntry::count());
        }
    }

    public function test_draft_approve_refuses_a_stale_deal_no_longer_awaiting_review(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->fundedDeal($brand, $creator);
        app(DraftService::class)->submitDraft($deal, "deals/{$deal->id}/drafts/draft.mp4");
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'in_hold', 'approved_at' => now()]);

        try {
            app(DraftService::class)->reviewDraft($stale, 'approve');
            $this->fail('Approving a deal no longer awaiting review must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Payout::count());
        }
    }

    public function test_finalise_approval_refuses_a_deal_not_awaiting_review(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->fundedDeal($brand, $creator);
        app(DraftService::class)->submitDraft($deal, "deals/{$deal->id}/drafts/draft.mp4");
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'in_hold', 'approved_at' => now()]);

        try {
            app(EscrowService::class)->finaliseApproval($stale);
            $this->fail('Finalising approval twice must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Payout::count());
        }
    }

    public function test_refund_deal_refuses_when_holds_are_no_longer_held(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->approvedDeal($brand, $creator);
        $escrow = app(EscrowService::class);
        $held = (int) $deal->escrowHolds()->where('status', 'held')->sum('amount_minor');
        $escrow->refundDeal($deal->fresh(), $held, 'first-refund');
        $refunds = WalletLedgerEntry::query()->where('kind', 'refund')->count();

        try {
            $escrow->refundDeal($deal->fresh(), $held, 'second-refund');
            $this->fail('Refunding already-refunded escrow must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame($refunds, WalletLedgerEntry::query()->where('kind', 'refund')->count());
        }
    }

    public function test_payout_confirm_refuses_a_stale_ready_payout_already_paid_out(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->approvedDeal($brand, $creator);
        $payout = Payout::query()->where('deal_id', $deal->id)->firstOrFail();
        $payout->forceFill(['status' => 'ready'])->save();
        $stale = Payout::query()->findOrFail($payout->id);
        Payout::query()->whereKey($payout->id)->update(['status' => 'paid_out', 'paid_out_at' => now()]);

        try {
            app(EscrowService::class)->confirmReceipt($stale);
            $this->fail('Confirming an already-paid payout must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, WalletLedgerEntry::query()->where('kind', 'payout_received')->count());
        }
    }

    public function test_non_escrow_confirm_refuses_a_stale_deal_already_paid_out(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = Deal::create([
            'reference' => 'TS-91002', 'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id, 'title' => 'Reel',
            'amount_minor' => 1_000_000, 'status' => 'funded',
        ]);
        $deal->forceFill(['payout_method' => 'p2p'])->save();
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'paid_out', 'paid_out_at' => now()]);

        $refused = false;
        try {
            app(DealPayoutService::class)->confirmReceipt($stale, $creator);
        } catch (RuntimeException) {
            $refused = true;
        }
        $this->assertTrue($refused, 'Confirming an already-paid deal must be refused.');
        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    public function test_payout_rail_switch_refuses_a_stale_deal_already_funded(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = Deal::create([
            'reference' => 'TS-91003', 'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id, 'title' => 'Reel',
            'amount_minor' => 1_000_000, 'status' => 'awaiting_escrow',
        ]);
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'funded', 'funded_at' => now()]);

        $refused = false;
        try {
            app(DealPayoutService::class)->selectMethod($stale, PayoutMethod::P2p, 'wise');
        } catch (RuntimeException) {
            $refused = true;
        }
        $this->assertTrue($refused, 'Switching the rail after funding must be refused.');
        $this->assertNotSame('p2p', $deal->fresh()->payout_method);
    }

    public function test_dispute_resolve_refuses_a_stale_open_dispute_already_closed(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->approvedDeal($brand, $creator);
        $dispute = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brand->id,
            'reason' => 'quality', 'description' => 'Poor quality.', 'status' => 'open',
        ]);
        $stale = Dispute::query()->findOrFail($dispute->id);
        app(DisputeService::class)->resolve($dispute->fresh(), $this->admin(), 'closed', 'No action.');

        try {
            app(DisputeService::class)->resolve($stale, $this->admin(), 'resolved_refund', 'Refund.');
            $this->fail('Resolving an already-closed dispute must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('closed', $dispute->fresh()->status);
            $this->assertSame(0, WalletLedgerEntry::query()->where('kind', 'refund')->count());
        }
    }

    public function test_challenge_judge_refuses_a_stale_pool_already_judged(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $pool = app(ChallengeService::class)->createPool($brand, [
            'hashtag' => '#clip', 'theme' => 'Food', 'participant_limit' => 10,
            'pool_amount_minor' => 1_000_000, 'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7),
        ]);
        $stale = $pool->fresh();
        $pool->forceFill(['status' => 'judged', 'judged_at' => now()])->save();

        try {
            app(ChallengeService::class)->judge($stale);
            $this->fail('Judging an already-judged pool must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Deal::count());
        }
    }

    public function test_challenge_record_views_adds_to_the_locked_count_not_a_stale_one(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $service = app(ChallengeService::class);
        $pool = $service->createPool($brand, [
            'hashtag' => '#clip', 'theme' => 'Food', 'participant_limit' => 10,
            'pool_amount_minor' => 1_000_000, 'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7),
        ]);
        $entry = $service->submitEntry($pool, $creator, 'https://example.com/video-1');
        $stale = $entry->fresh();
        $entry->forceFill(['counted_views' => 100])->save();

        $updated = $service->recordViews($stale, 50);

        $this->assertSame(150, (int) $updated->counted_views);
    }

    public function test_ugc_buy_refuses_a_stale_listing_already_sold(): void
    {
        $creator = $this->makeUser('Creator', 'c@example.com');
        $creator->creatorProfile()->create([
            'display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code',
        ]);
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $listing = $creator->ugcListings()->create([
            'title' => 'Test video', 'description' => 'A ready-made food video.',
            'niche' => 'food', 'duration_seconds' => 30,
            'video_path' => 'ugc/videos/test.mp4', 'currency' => 'BDT',
            'nonexclusive_price_minor' => 100_000, 'exclusive_price_minor' => 250_000,
        ]);
        $stale = $listing->fresh();
        $listing->forceFill(['status' => 'sold'])->save();

        try {
            app(UgcPurchaseService::class)->buy($stale, $brand, 'exclusive');
            $this->fail('Buying an already-sold listing must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, UgcLicense::count());
            $this->assertSame(0, Deal::count());
        }
    }

    public function test_subscribe_rechecks_mode_from_the_locked_user_row(): void
    {
        $user = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $stale = User::query()->findOrFail($user->id);
        User::query()->whereKey($user->id)->update(['active_mode' => Mode::Brand->value]);

        try {
            app(SubscriptionService::class)->subscribe($stale, SubscriptionPlan::CreatorBoost);
            $this->fail('Creator Boost in Brand mode must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Subscription::count());
        }
    }

    public function test_renew_extends_the_locked_end_date_not_a_stale_one(): void
    {
        $user = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $subscription = app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
        $stale = Subscription::query()->findOrFail($subscription->id);
        $dbEnd = now()->addMonths(2)->startOfSecond();
        Subscription::query()->whereKey($subscription->id)->update(['ends_at' => $dbEnd]);

        $renewed = app(SubscriptionService::class)->renew($stale);

        $this->assertSame($dbEnd->copy()->addMonth()->toDateTimeString(), $renewed->fresh()->ends_at->toDateTimeString());
    }

    public function test_referral_mark_paid_refuses_a_stale_pending_payout_already_paid(): void
    {
        $payee = $this->makeUser('Referrer', 'r@example.com');
        $payout = ReferralPayout::create([
            'user_id' => $payee->id, 'period_month' => '2026-12',
            'total_minor' => 50_000, 'currency' => 'BDT', 'status' => ReferralPayout::STATUS_PENDING,
        ]);
        $stale = ReferralPayout::query()->findOrFail($payout->id);
        ReferralPayout::query()->whereKey($payout->id)->update([
            'status' => ReferralPayout::STATUS_PAID, 'external_reference' => 'TXN-1', 'paid_at' => now(),
        ]);

        try {
            app(ReferralLedgerService::class)->markPayoutPaid($stale, 'Nagad', 'TXN-2', $this->admin());
            $this->fail('Marking an already-paid payout paid must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('TXN-1', $payout->fresh()->external_reference);
        }
    }

    public function test_admin_ledger_mark_paid_does_not_rewrite_a_stale_pending_row_already_paid(): void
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
            'reference' => 'TS-91004', 'brand_user_id' => $owner->id,
            'creator_user_id' => $creator->id, 'title' => 'Test deal',
            'amount_minor' => 1_000_000, 'currency' => 'BDT', 'status' => 'paid_out', 'paid_out_at' => now(),
        ]);
        $row = $ledger->recordCompletedDeal($deal->refresh());
        $this->assertNotNull($row);
        $stale = $row->fresh();
        $paidAt = now()->subDay()->startOfSecond();
        $row->forceFill(['status' => 'paid', 'paid_at' => $paidAt])->save();

        $result = (new AdminReferralLedgerService)->markPaid($stale, $this->admin());

        $this->assertSame($paidAt->toDateTimeString(), $result->fresh()->paid_at->toDateTimeString());
    }

    public function test_admin_payment_correction_refuses_a_stale_deal_already_refunded(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $deal = $this->fundedDeal($brand, $creator);
        $stale = Deal::query()->findOrFail($deal->id);
        Deal::query()->whereKey($deal->id)->update(['status' => 'refunded']);

        try {
            app(DealAdminActions::class)->correctPaymentStatus($stale, 'refunded', 'Duplicate correction', $this->admin());
            $this->fail('Correcting an already-refunded deal to refunded must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, WalletLedgerEntry::query()->where('kind', 'refund')->count());
        }
    }

    public function test_clipping_finalize_returns_null_for_a_stale_posted_deal_already_finalised(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com');
        $campaign = $this->makeCampaign($brand, [
            'is_clipping' => true, 'clipping_rate_per_1000_minor' => 1200,
        ]);
        $service = app(ClippingDealService::class);
        $deal = $service->hire($campaign, $this->applyTo($creator, $campaign));
        $service->fund($deal->fresh());
        $clipping = $service->submitPostLink($deal->fresh(), 'https://example.com/post/1', now()->subDays(31));
        $service->recordSnapshot($clipping->fresh(), 10_000);
        $stale = $clipping->fresh();
        Deal::query()->whereKey($deal->id)->update(['status' => 'in_hold', 'approved_at' => now()]);

        $result = $service->finalize($stale);

        $this->assertNull($result);
        $this->assertSame(0, Payout::count());
        $this->assertSame(0, WalletLedgerEntry::query()->where('kind', 'refund')->count());
    }
}
