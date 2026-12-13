<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Payments\EscrowService;
use App\Enums\Mode;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WS-5A (A1 + A2): finalize() finishes the money side — escrow holds get
 * release_at, the creator gets a queued Payout, and the unspent budget
 * is refunded to the brand's ledger. The snapshot endpoint forces
 * source='manual' and the deal page labels snapshot sources honestly.
 */
class ClippingFinalizeMoneyTest extends TestCase
{
    use RefreshDatabase;

    // -- A1: finalize money completion ------------------------------------

    public function test_finalize_stamps_hold_release_at_queues_payout_and_refunds_unspent_budget(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');

        // 5,000 views inside the window, recorded via the API path.
        app(ClippingDealService::class)->recordSnapshot(
            $deal->clippingDeal, 5000, 'api', CarbonImmutable::parse('2026-12-11 10:00:00'),
        );

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertEquals(CarbonImmutable::parse('2027-01-13 10:00:00'), $deal->payout_release_at);

        // 5,000 views x BDT 12 / 1,000 = BDT 60 = 6,000 minor earned of the
        // BDT 100 (10,000 minor) budget; 30% cut = 1,800; 1st deal, no cashback.
        $this->assertSame(6000, (int) $deal->amount_minor);
        $this->assertSame(4200, (int) $deal->creator_net_minor);

        // The escrow hold now carries the release date, so releaseDue()
        // can release it (before this fix release_at stayed NULL forever).
        $hold = $deal->escrowHolds()->firstOrFail();
        $this->assertEquals(CarbonImmutable::parse('2027-01-13 10:00:00'), $hold->release_at);

        // A queued payout for the creator's net, released with the hold.
        $this->assertDatabaseHas('payouts', [
            'deal_id' => $deal->id,
            'user_id' => $creator->id,
            'amount_minor' => 4200,
            'status' => 'queued',
        ]);
        $payout = $deal->payouts()->firstOrFail();
        $this->assertEquals(CarbonImmutable::parse('2027-01-13 10:00:00'), $payout->hold_release_at);

        // Unspent budget (10,000 - 6,000) refunded to the brand's ledger.
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $brand->id,
            'deal_id' => $deal->id,
            'kind' => 'refund',
            'amount_minor' => 4000,
            'reference' => $deal->reference,
        ]);

        // Past the hold, EscrowService::releaseDue() releases the hold and
        // moves the payout to ready.
        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        [$holds, $payouts] = app(EscrowService::class)->releaseDue();
        $this->assertSame([1, 1], [$holds, $payouts]);
        $this->assertSame('released', $hold->fresh()->status);
        $this->assertSame('ready', $payout->fresh()->status);
    }

    public function test_finalize_creates_no_payout_when_creator_net_is_zero_but_refunds_the_full_budget(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');

        // No snapshots at all: zero views, zero earnings.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(0, (int) $deal->creator_net_minor);

        $this->assertDatabaseMissing('payouts', ['deal_id' => $deal->id]);
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $brand->id,
            'deal_id' => $deal->id,
            'kind' => 'refund',
            'amount_minor' => 10000,
        ]);
        $this->assertNotNull($deal->escrowHolds()->firstOrFail()->release_at);
    }

    public function test_finalize_records_no_refund_when_earnings_equal_the_budget(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://www.facebook.com/reel/123456789012345/');

        // 8,334 views x BDT 12 / 1,000 = BDT 100.008 → capped at the BDT 100 budget.
        app(ClippingDealService::class)->recordSnapshot(
            $deal->clippingDeal, 8334, 'api', CarbonImmutable::parse('2026-12-11 10:00:00'),
        );

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame(10000, (int) $deal->amount_minor);
        $this->assertSame(7000, (int) $deal->creator_net_minor);

        $this->assertDatabaseMissing('wallet_ledger', [
            'user_id' => $brand->id,
            'deal_id' => $deal->id,
            'kind' => 'refund',
        ]);
        $this->assertDatabaseHas('payouts', [
            'deal_id' => $deal->id,
            'user_id' => $creator->id,
            'amount_minor' => 7000,
            'status' => 'queued',
        ]);
    }

    // -- A2: manual source, honestly labelled -------------------------------

    public function test_snapshot_endpoint_forces_manual_source_even_when_api_is_posted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://example.com/post/1');

        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 5000, 'source' => 'api', 'read_at' => '2026-12-11 10:00:00',
        ])->assertRedirect();

        // A direct POST must not be able to claim 'api'.
        $this->assertDatabaseHas('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'views_total' => 5000,
            'source' => 'manual',
        ]);
        $this->assertDatabaseMissing('clipping_view_snapshots', [
            'clipping_deal_id' => $deal->clippingDeal->id,
            'source' => 'api',
        ]);
    }

    public function test_deal_page_labels_snapshot_sources_honestly_and_has_no_source_select(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $creator, $deal] = $this->postedDeal('https://example.com/post/1');

        $service = app(ClippingDealService::class);
        $service->recordSnapshot($deal->clippingDeal, 4500, 'api', CarbonImmutable::parse('2026-12-11 10:00:00'));
        $service->recordSnapshot($deal->clippingDeal, 5000, 'manual', CarbonImmutable::parse('2026-12-12 10:00:00'));

        $this->actingAs($brand)->get(route('clipping.deals.show', $deal))->assertOk()
            ->assertSee('4,500 views · API', false)
            ->assertSee('5,000 views · Manual entry', false)
            ->assertDontSee('views · api', false)
            ->assertDontSee('views · manual', false)
            ->assertDontSee('name="source"', false);
    }

    // -- helpers -----------------------------------------------------------

    /** A funded clipping deal, ready for submitPostLink. */
    private function fundedDeal(): Deal
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $creator = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        $service = app(ClippingDealService::class);
        $campaign = $service->createCampaign($brand, [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000_minor' => 1200,
            'budget_minor' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ]);
        $application = $service->apply($campaign, $creator);
        $deal = $service->hire($campaign, $application);
        $service->fund($deal);

        return $deal->fresh();
    }

    /** A posted deal (window started 2026-12-06 10:00) with the given post link. */
    private function postedDeal(string $postUrl): array
    {
        $deal = $this->fundedDeal();
        $brand = $deal->brand;
        $creator = User::findOrFail($deal->creator_user_id);

        app(ClippingDealService::class)->submitPostLink(
            $deal,
            $postUrl,
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        return [$brand, $creator, $deal->fresh()];
    }
}
