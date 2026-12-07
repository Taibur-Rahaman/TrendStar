<?php

namespace Tests\Feature;

use App\Domain\LaneI\LiveAffiliateService;
use App\Domain\LaneI\LiveSessionService;
use App\Models\BrandProfile;
use App\Models\LiveSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveAffiliateTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_sale_uses_session_rate_and_thirty_percent_cut_with_seven_day_hold(): void
    {
        [$session, $creator] = $this->liveSession(15);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $sale = (new LiveAffiliateService)->recordSale($session, 100_000); // BDT 1,000 sale

        $this->assertSame(15, $sale->rate_percent);
        $this->assertSame(15_000, $sale->commission_minor); // 15% of the sale
        $this->assertSame(4_500, $sale->platform_cut_minor); // 30% of the commission
        $this->assertSame(10_500, $sale->creator_net_minor); // commission minus the cut
        $this->assertSame($creator->id, $sale->creator_user_id);
        $this->assertSame('in_hold', $sale->status);
        $this->assertEquals(CarbonImmutable::parse('2026-12-13 10:00:00'), $sale->payout_release_at);
    }

    public function test_record_sale_uses_the_ten_percent_default_when_the_session_sets_no_rate(): void
    {
        [$session] = $this->liveSession(null); // no rate on the session

        $sale = (new LiveAffiliateService)->recordSale($session, 100_000);

        $this->assertSame(10, $sale->rate_percent);
        $this->assertSame(10_000, $sale->commission_minor);
        $this->assertSame(3_000, $sale->platform_cut_minor);
        $this->assertSame(7_000, $sale->creator_net_minor);
    }

    public function test_public_summary_returns_final_amounts_only_never_the_promo_code(): void
    {
        [$session] = $this->liveSession(20); // session carries promo code WINTER10

        $sale = (new LiveAffiliateService)->recordSale($session, 50_000);
        $summary = LiveAffiliateService::publicSummary($sale);

        $this->assertSame(50_000, $summary['sale_amount_minor']);
        $this->assertSame(10_000, $summary['commission_minor']);
        $this->assertSame(7_000, $summary['creator_net_minor']);
        $this->assertArrayNotHasKey('promo_code', $summary);
        $this->assertStringNotContainsString('WINTER10', json_encode($summary));
    }

    /**
     * A live session ready for sales: scheduled, escrowed, started.
     *
     * @return array{0: LiveSession, 1: User}
     */
    private function liveSession(?int $rate): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);

        $profile = new BrandProfile(['company_name' => 'Northwind Tea']);
        $profile->user()->associate($brand)->save();

        $service = new LiveSessionService;
        $session = $service->schedule($brand, $creator, [
            'title' => 'Winter blend launch live',
            'scheduled_at' => '2026-12-10 18:00:00',
            'products' => [['name' => 'Tea Set', 'price_minor' => 250_000]],
            'flat_fee_minor' => 500_000,
            'affiliate_rate_percent' => $rate,
            'promo_code' => 'WINTER10',
            'takeover_instructions' => null,
        ]);
        $session = $service->markEscrowed($session);
        $session = $service->start($session);

        return [$session, $creator];
    }
}
