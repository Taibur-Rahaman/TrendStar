<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\LaneI\ChallengeService;
use App\Domain\LaneI\GiftingService;
use App\Domain\LaneI\LiveSessionService;
use App\Domain\Deals\DraftService;
use App\Domain\Payments\DealPayoutService;
use App\Domain\Payments\EscrowService;
use App\Domain\Social\OAuthConnectService;
use App\Domain\TriplePay\AffiliateTracker;
use App\Domain\TriplePay\TriplePayCalculator;
use App\Enums\Mode;
use App\Enums\PayoutMethod;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\ChallengePool;
use App\Models\Deal;
use App\Models\EscrowHold;
use App\Models\LiveSession;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Services\Admin\CommissionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Security fixes (audit 2026-12-09): one test per High/Medium fix, plus
 * L1/L3/L5/L6 where feasible. Each test first proves the previously-open
 * behaviour is now refused, then that the legitimate party still works.
 */
class SecurityFixesTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    // -- H1: Lane I authorization -----------------------------------------

    public function test_challenge_judge_requires_admin(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $pool = $this->pool($brand);

        // The marketplace brand that funded the pool cannot judge it.
        $this->actingAs($brand)->post("/challenges/{$pool->id}/judge")->assertForbidden();
        $this->actingAs($creator)->post("/challenges/{$pool->id}/judge")->assertForbidden();

        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->actingAs($admin, 'admin')->post("/challenges/{$pool->id}/judge")->assertRedirect();
        $this->assertSame('judged', $pool->fresh()->status);
    }

    public function test_challenge_views_restricted_to_pool_brand_or_entry_creator(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $otherCreator = $this->makeUser('Other', 'o@example.com', Mode::Creator);
        $pool = $this->pool($brand);
        $entry = app(ChallengeService::class)->submitEntry($pool, $creator, 'https://example.com/reel/1');

        $this->actingAs($stranger)->post("/challenge-entries/{$entry->id}/views", ['views' => 100])->assertForbidden();
        $this->actingAs($otherCreator)->post("/challenge-entries/{$entry->id}/views", ['views' => 100])->assertForbidden();

        $this->actingAs($creator)->post("/challenge-entries/{$entry->id}/views", ['views' => 100])->assertRedirect();
        $this->assertSame(100, (int) $entry->fresh()->counted_views);
        $this->actingAs($brand)->post("/challenge-entries/{$entry->id}/views", ['views' => 150])->assertRedirect();
        // Views accumulate within the reporting window (100 + 150).
        $this->assertSame(250, (int) $entry->fresh()->counted_views);
    }

    public function test_live_session_lifecycle_restricted_to_parties(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $session = $this->liveSession($brand, $creator);

        foreach (['escrow', 'start', 'complete', 'cancel'] as $action) {
            $this->actingAs($stranger)->post("/live-sessions/{$session->id}/{$action}")->assertForbidden();
        }

        // Brand puts it in escrow; creator starts and completes it.
        $this->actingAs($brand)->post("/live-sessions/{$session->id}/escrow")->assertRedirect();
        $this->assertSame('escrowed', $session->fresh()->status);
        $this->actingAs($creator)->post("/live-sessions/{$session->id}/start")->assertRedirect();
        $this->assertSame('live', $session->fresh()->status);
        $this->actingAs($creator)->post("/live-sessions/{$session->id}/complete", ['views' => 1000, 'comments' => 50, 'sales' => 5])->assertRedirect();
        $this->assertSame('completed', $session->fresh()->status);
    }

    public function test_affiliate_sale_requires_brand_and_order_reference(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $session = $this->liveSession($brand, $creator);

        // Sales can only be recorded for a live session — move it there.
        $this->actingAs($brand)->post("/live-sessions/{$session->id}/escrow")->assertRedirect();
        $this->actingAs($creator)->post("/live-sessions/{$session->id}/start")->assertRedirect();

        $this->actingAs($stranger)->post("/live-sessions/{$session->id}/sales", ['sale_amount' => 1000, 'order_reference' => 'ORD-1'])->assertForbidden();
        // The creator may not record their own sale — that fabricates earnings.
        $this->actingAs($creator)->post("/live-sessions/{$session->id}/sales", ['sale_amount' => 1000, 'order_reference' => 'ORD-1'])->assertForbidden();

        $this->actingAs($brand)->post("/live-sessions/{$session->id}/sales", ['sale_amount' => 1000])->assertSessionHasErrors('order_reference');
        $this->actingAs($brand)->post("/live-sessions/{$session->id}/sales", ['sale_amount' => 1000, 'order_reference' => 'ORD-123'])->assertRedirect();

        $this->assertDatabaseHas('live_affiliate_sales', [
            'live_session_id' => $session->id, 'order_reference' => 'ORD-123', 'sale_amount_minor' => 100000,
        ]);
    }

    public function test_gift_shipments_scoped_to_parties(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $shipment = app(GiftingService::class)->seed($brand, $creator, 'Sample Box');

        // A stranger sees no shipments and cannot transition one.
        $this->actingAs($stranger)->get('/gifts')->assertOk()->assertDontSee('Sample Box');
        $this->actingAs($stranger)->post("/gifts/{$shipment->id}/transition", ['status' => 'shipped'])->assertForbidden();

        $this->actingAs($brand)->get('/gifts')->assertOk()->assertSee('Sample Box');
        $this->actingAs($creator)->post("/gifts/{$shipment->id}/transition", ['status' => 'shipped'])->assertRedirect();
        $this->assertSame('shipped', $shipment->fresh()->status);
    }

    // -- H2: payout rail / receipt confirmation ----------------------------

    public function test_only_the_brand_can_switch_the_payout_rail(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));

        $this->actingAs($creator)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertForbidden();
        $this->actingAs($stranger)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertForbidden();

        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertRedirect(route('deals.payout', $deal));
        $this->assertSame('p2p', $deal->fresh()->payout_method);
    }

    public function test_payout_rail_change_is_logged_with_deal_and_actor(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));

        Log::spy();

        // A refused switch logs nothing — the creator cannot switch the rail.
        $this->actingAs($creator)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertForbidden();
        Log::shouldNotHaveReceived('info', ['deal.payout_rail_changed', \Mockery::any()]);

        // A successful switch logs the money decision with deal + actor.
        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertRedirect(route('deals.payout', $deal));
        Log::shouldHaveReceived('info', ['deal.payout_rail_changed', \Mockery::on(
            fn (array $context): bool => $context['deal_id'] === $deal->id
                && $context['actor_user_id'] === $brand->id
                && $context['previous_method'] === 'escrow'
                && $context['method'] === 'p2p'
                && $context['channel'] === 'wise'
        )]);
    }

    public function test_payout_rail_is_locked_once_the_deal_is_funded(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->fundedDeal($brand, $creator);

        // The brand can no longer strip the guarantee by switching the rail:
        // the policy locks the rail once the deal leaves awaiting_escrow.
        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertForbidden();
        $this->assertSame('escrow', $deal->fresh()->payout_method);
        $this->assertTrue((bool) $deal->fresh()->guarantee_applies);

        // Defense in depth: the service refuses the switch too.
        $this->expectException(\RuntimeException::class);
        app(DealPayoutService::class)->selectMethod($deal->fresh(), PayoutMethod::P2p, 'wise');
    }

    public function test_confirm_receipt_requires_a_closable_state(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));

        // The receipt-confirm route sits behind the deal-close gate.
        $this->answerSource($creator, 'deal_close');

        // A fresh awaiting_escrow deal has done no work — it cannot close.
        $this->actingAs($brand)->patch(route('deals.payout.update', $deal), $this->p2pPayload())->assertRedirect(route('deals.payout', $deal));
        $this->actingAs($creator)->post(route('deals.payout.confirm', $deal))->assertSessionHasErrors('payout');
        $this->assertNotSame('paid_out', $deal->fresh()->status);

        // Once work has progressed (in_hold) a P2P deal can close here.
        $deal->forceFill(['status' => 'in_hold'])->save();
        $this->actingAs($creator)->post(route('deals.payout.confirm', $deal))->assertRedirect();
        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    public function test_confirm_receipt_refuses_an_open_escrow_hold(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));
        $this->answerSource($creator, 'deal_close');
        app(DealPayoutService::class)->selectMethod($deal, PayoutMethod::P2p, 'wise', ['account_reference' => 'WISE-1']);
        $deal = app(EscrowService::class)->fund($deal);

        $this->assertTrue($deal->escrowHolds()->where('status', 'held')->exists());
        $this->actingAs($creator)->post(route('deals.payout.confirm', $deal))->assertSessionHasErrors('payout');
        $this->assertNotSame('paid_out', $deal->fresh()->status);
    }

    public function test_confirm_receipt_refuses_unpaid_escrow_payouts(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->hireDeal($this->applyTo($creator, $this->makeCampaign($brand)));
        $this->answerSource($creator, 'deal_close');
        app(DealPayoutService::class)->selectMethod($deal, PayoutMethod::P2p, 'wise', ['account_reference' => 'WISE-1']);
        $deal = app(EscrowService::class)->fund($deal);
        app(DraftService::class)->submitDraft($deal, "deals/{$deal->id}/drafts/draft.mp4", 'Draft is ready.');
        $deal = app(DraftService::class)->reviewDraft($deal->fresh(), 'approve');
        // The draft was approved, so payouts are queued; the hold was
        // released, so the queued payouts are the remaining blocker.
        app(EscrowService::class)->releaseDeal($deal->fresh());

        $this->assertSame('in_hold', $deal->fresh()->status);
        $this->actingAs($creator)->post(route('deals.payout.confirm', $deal))->assertSessionHasErrors('payout');
        $this->assertNotSame('paid_out', $deal->fresh()->status);
    }

    // -- M1: promo-code commission clamp ----------------------------------

    public function test_promo_code_commission_is_validated_and_clamped(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->fundedDeal($brand, $creator);

        // 1,000,000 bps is 10,000% — the controller rejects it.
        $this->actingAs($creator)->post("/deals/{$deal->id}/promo-code", ['commission_bps' => 1000000])->assertSessionHasErrors('commission_bps');
        $this->assertDatabaseMissing('promo_codes', ['creator_user_id' => $creator->id]);

        $this->actingAs($creator)->post("/deals/{$deal->id}/promo-code", ['commission_bps' => 5000])->assertRedirect();
        $this->assertDatabaseHas('promo_codes', ['creator_user_id' => $creator->id, 'commission_bps' => 5000]);

        // Defense in depth: the tracker and the calculator clamp anyway.
        // (A fresh creator+campaign pair: issueCode returns the existing
        // code for the pair used above.)
        $freshCreator = $this->makeUser('Fresh', 'fresh@example.com', Mode::Creator);
        $this->assertSame(10000, (int) app(AffiliateTracker::class)->issueCode($freshCreator->id, $deal->campaign_id, 999999)->commission_bps);
        $this->assertSame(100000, app(TriplePayCalculator::class)->commission(100000, 1000000));
    }

    // -- M3: clipping fund moves money --------------------------------------

    public function test_clipping_fund_creates_escrow_hold_ledger_and_payment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator] = [$this->clippingBrand(), $this->clippingCreator()];
        $campaign = $this->postClippingCampaign($brand);

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        // The clipping hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $deal = Deal::where('source', 'clipping')->firstOrFail();
        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();

        $deal = $deal->fresh();
        $this->assertSame('funded', $deal->status);
        $this->assertDatabaseHas('escrow_holds', ['deal_id' => $deal->id, 'amount_minor' => $deal->amount_minor, 'status' => 'held']);
        $this->assertDatabaseHas('wallet_ledger', ['deal_id' => $deal->id, 'kind' => 'escrow_funded']);
        $this->assertDatabaseHas('payments', ['deal_id' => $deal->id]);
    }

    // -- M4: social OAuth sandbox -------------------------------------------

    public function test_social_sandbox_is_off_by_default_and_env_gated(): void
    {
        // The default is off (opt-in only).
        $this->assertFalse((bool) config('trendstar.social.sandbox'));

        $service = app(OAuthConnectService::class);
        $this->assertFalse($service->isSandbox());

        // Explicitly enabled in a local/testing environment it works.
        config(['trendstar.social.sandbox' => true]);
        $this->assertTrue($service->isSandbox());

        // Production ignores the flag and fails closed.
        app()->instance('env', 'production');
        $this->assertFalse($service->isSandbox());
    }

    // -- M5: clipping campaigns need Brand mode -----------------------------

    public function test_clipping_campaign_requires_brand_mode(): void
    {
        $creatorMode = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $this->actingAs($creatorMode)->post('/clipping/campaigns', $this->clippingCampaignPayload())->assertForbidden();

        $brandMode = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $this->actingAs($brandMode)->post('/clipping/campaigns', $this->clippingCampaignPayload())->assertRedirect();
        $this->assertDatabaseHas('campaigns', ['title' => 'Clip this', 'is_clipping' => true]);
    }

    // -- M6: portfolio views labelled self-reported -------------------------

    public function test_portfolio_views_are_labelled_self_reported(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Raisa Karim', 'raisa@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload());
        $profile = $user->creatorProfile()->firstOrFail();
        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Slow-cooked beef',
            'media_url' => 'https://www.instagram.com/reel/abc123/',
            'platform' => 'instagram',
            'views' => 210000,
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 720, 1280),
        ])->assertRedirect();

        $this->get("/creators/{$profile->id}")->assertOk()->assertSee('self-reported');
    }

    // -- L1: deal-chat report checks the message belongs to the chat --------

    public function test_report_rejects_a_message_from_another_conversation(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        [$brand2, $creator2, $deal2, $conversation2] = $this->fundedPair('2');

        $message = $conversation->messages()->create(['user_id' => $creator->id, 'body' => 'Hello there.']);
        $otherMessage = $conversation2->messages()->create(['user_id' => $creator2->id, 'body' => 'Other chat.']);

        // Reporting deal 2's message through deal 1's conversation: 404.
        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages/{$otherMessage->id}/report", ['reason' => 'Spam'])->assertNotFound();

        // Reporting the conversation's own message works.
        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages/{$message->id}/report", ['reason' => 'Spam'])->assertRedirect();
        $this->assertTrue($message->fresh()->is_flagged);
    }

    // -- L3: admin commission settings cross-check --------------------------

    public function test_cashback_cannot_exceed_commission(): void
    {
        $super = Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);

        $this->actingAs($super, 'admin')->patch(route('admin.settings.commission.update'), [
            'creator_commission_percent' => 10, 'monthly_cashback_percent' => 20,
        ])->assertSessionHasErrors('locked');

        // A valid pair saves.
        $this->actingAs($super, 'admin')->patch(route('admin.settings.commission.update'), [
            'creator_commission_percent' => 30, 'monthly_cashback_percent' => 10,
        ])->assertRedirect();
        $this->assertSame(30, CommissionSettings::effectiveValue('creator_commission_percent'));
        $this->assertSame(10, CommissionSettings::effectiveValue('monthly_cashback_percent'));

        // Lowering the commission alone below the existing cashback is
        // caught too (effective-value check, not a field rule).
        $this->actingAs($super, 'admin')->patch(route('admin.settings.commission.update'), [
            'creator_commission_percent' => 5,
        ])->assertSessionHasErrors('locked');
    }

    // -- L5: password reset invalidates the target's sessions ---------------

    public function test_password_reset_invalidates_target_admin_sessions(): void
    {
        $super = Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);
        $ops = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);

        $loginKey = 'login_admin_'.sha1(\Illuminate\Auth\SessionGuard::class);
        DB::table('sessions')->insert([
            ['id' => 'target-session', 'user_id' => null, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => serialize([$loginKey => $ops->id, '_token' => 'x']), 'last_activity' => now()->timestamp],
            ['id' => 'other-session', 'user_id' => null, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => serialize([$loginKey => $super->id, '_token' => 'x']), 'last_activity' => now()->timestamp],
        ]);

        $this->actingAs($super, 'admin')->post(route('admin.admins.password', $ops->id), [
            'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
        ])->assertRedirect();

        $this->assertTrue(Hash::check('brand-new-secret-1', $ops->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
    }

    // -- L6: UGC videos on the private disk ---------------------------------

    public function test_ugc_video_is_stored_on_private_disk_and_downloaded_from_it(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $creator->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code']);

        $video = UploadedFile::fake()->create('demo.mp4', 100, 'video/mp4');
        $this->actingAs($creator)->post('/ugc', [
            'title' => 'Demo reel',
            'description' => 'A demo reel.',
            'niche' => 'food',
            'video' => $video,
            'price' => 5000,
        ])->assertRedirect();

        $listing = \App\Models\UgcListing::firstOrFail();
        Storage::disk('local')->assertExists($listing->video_path);
        Storage::disk('public')->assertMissing($listing->video_path);

        // The buying brand buys it, then downloads it through the gated route.
        $this->actingAs($brand)->post("/ugc/{$listing->id}/buy", ['license_type' => 'non_exclusive'])->assertRedirect();
        $license = \App\Models\UgcLicense::firstOrFail();
        $this->actingAs($brand)->get(route('ugc.download', $license))->assertOk();
    }

    // -- helpers ------------------------------------------------------------

    private function fundedPair(string $suffix = ''): array
    {
        $brand = $this->makeUser('Brand'.$suffix, "b{$suffix}@example.com", Mode::Brand);
        $creator = $this->makeUser('Creator'.$suffix, "c{$suffix}@example.com", Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        // The chat routes sit behind the first-chat gate, per pair per deal.
        $this->answerSource($creator, 'first_chat', $brand, $deal);
        $this->answerSource($brand, 'first_chat', $creator, $deal);

        return [$brand, $creator, $deal, $deal->conversation];
    }

    private function pool(User $brand): ChallengePool
    {
        return app(ChallengeService::class)->createPool($brand, [
            'hashtag' => '#WinterGlow',
            'theme' => 'Winter glow routine',
            'participant_limit' => 12,
            'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7)->format('Y-m-d H:i:s'),
        ]);
    }

    private function liveSession(User $brand, User $creator): LiveSession
    {
        return app(LiveSessionService::class)->schedule($brand, $creator, [
            'title' => 'Winter blend launch live',
            'scheduled_at' => '2026-12-10 18:00:00',
            'products' => [['name' => 'Tea Set', 'price_minor' => 250_000, 'url' => 'https://example.com/tea-set']],
            'flat_fee_minor' => 500_000,
            'affiliate_rate_percent' => 15,
            'promo_code' => 'WINTER10',
            'takeover_instructions' => 'Take over the brand page for one hour.',
        ]);
    }

    private function clippingBrand(): User
    {
        return User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
    }

    private function clippingCreator(): User
    {
        $user = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $user->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code']);

        return $user;
    }

    private function clippingCampaignPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 12,
            'budget' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ], $overrides);
    }

    private function postClippingCampaign(User $brand): Campaign
    {
        $this->actingAs($brand)->post('/clipping/campaigns', $this->clippingCampaignPayload())->assertRedirect();

        return Campaign::where('title', 'Clip this')->firstOrFail();
    }

    private function creatorPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Raisa Karim',
            'nickname' => 'Raisa',
            'bio' => 'Food reels from Dhaka.',
            'city' => 'Dhaka',
            'niches' => ['food'],
            'languages' => ['bangla', 'english'],
            'handles' => ['instagram' => '@raisa.food', 'facebook' => 'raisafOOD', 'tiktok' => '', 'youtube' => ''],
            'followers_count' => 84000,
            'avg_views_last_10' => 142000,
            'engagement_rate' => '6.8',
            'audience_age_range' => '18-24',
            'audience_locations' => 'Dhaka, Chattogram',
            'available_for_work' => '1',
        ], $overrides);
    }

    private function p2pPayload(): array
    {
        return [
            'payout_method' => 'p2p',
            'payout_channel' => 'wise',
            'account_reference' => 'WISE-1',
            'risk_acknowledged' => '1',
        ];
    }
}
