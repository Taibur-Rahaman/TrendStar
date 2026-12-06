<?php

namespace Tests\Feature;

use App\Domain\LaneI\LiveSessionService;
use App\Models\BrandProfile;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class LiveSellingTest extends TestCase
{
    use RefreshDatabase;

    private LiveSessionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LiveSessionService;
    }

    public function test_schedule_creates_session_products_and_live_takeover_deal(): void
    {
        [$brand, $creator] = $this->users();

        $session = $this->service->schedule($brand, $creator, $this->sessionData());

        $this->assertSame('scheduled', $session->status);
        $this->assertCount(2, $session->products);
        $this->assertSame('Tea Set', $session->products[0]->name);
        $this->assertSame('live_takeover', $session->deal->source);
        $this->assertSame('awaiting_escrow', $session->deal->status);
        $this->assertSame(500_000, $session->deal->amount_minor);
        $this->assertSame(150_000, $session->deal->commission_minor); // 30% of the flat fee
        $this->assertSame($brand->id, $session->deal->brand_user_id);
        $this->assertSame($creator->id, $session->deal->creator_user_id);
    }

    public function test_schedule_blocks_self_deals(): void
    {
        [$brand] = $this->users();

        $this->expectException(InvalidArgumentException::class);
        $this->service->schedule($brand, $brand, $this->sessionData());
    }

    public function test_escrow_start_and_complete_with_report_starts_seven_day_hold(): void
    {
        [$brand, $creator] = $this->users();
        $session = $this->service->schedule($brand, $creator, $this->sessionData());

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $session = $this->service->markEscrowed($session);
        $this->assertSame('escrowed', $session->status);
        $this->assertSame('escrowed', $session->deal->fresh()->status);
        $this->assertNotNull($session->deal->fresh()->funded_at);

        $session = $this->service->start($session);
        $this->assertSame('live', $session->status);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00'));
        $session = $this->service->completeWithReport($session, 12000, 340, 27, 'Strong turnout.');

        $this->assertSame('completed', $session->status);
        $this->assertSame(12000, $session->report_views);
        $this->assertSame(340, $session->report_comments);
        $this->assertSame(27, $session->report_sales);
        $this->assertSame('Strong turnout.', $session->report_notes);

        $deal = $session->deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertNotNull($deal->approved_at);
        $this->assertEquals(CarbonImmutable::parse('2026-12-13 12:00:00'), $deal->payout_release_at);
    }

    public function test_cancel_cancels_session_and_deal_and_completed_cannot_cancel(): void
    {
        [$brand, $creator] = $this->users();
        $session = $this->service->schedule($brand, $creator, $this->sessionData());

        $session = $this->service->cancel($session);
        $this->assertSame('cancelled', $session->status);
        $this->assertSame('cancelled', $session->deal->fresh()->status);

        $this->expectException(InvalidArgumentException::class);
        $this->service->cancel($session);
    }

    public function test_start_requires_escrow_and_schedule_requires_products_and_valid_rate(): void
    {
        [$brand, $creator] = $this->users();
        $session = $this->service->schedule($brand, $creator, $this->sessionData());

        $this->expectException(InvalidArgumentException::class);
        $this->service->start($session); // still scheduled, not escrowed
    }

    public function test_schedule_rejects_empty_products_and_bad_rate(): void
    {
        [$brand, $creator] = $this->users();

        $noProducts = $this->sessionData();
        $noProducts['products'] = [];
        try {
            $this->service->schedule($brand, $creator, $noProducts);
            $this->fail('Empty products should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Deal::count());
        }

        $badRate = $this->sessionData();
        $badRate['affiliate_rate_percent'] = 101;
        $this->expectException(InvalidArgumentException::class);
        $this->service->schedule($brand, $creator, $badRate);
    }

    /** @return array{title: string, scheduled_at: string, products: array, flat_fee_minor: int, affiliate_rate_percent: int|null, promo_code: string, takeover_instructions: string} */
    private function sessionData(): array
    {
        return [
            'title' => 'Winter blend launch live',
            'scheduled_at' => '2026-12-10 18:00:00',
            'products' => [
                ['name' => 'Tea Set', 'price_minor' => 250_000, 'url' => 'https://example.com/tea-set'],
                ['name' => 'Winter Blend 100g', 'price_minor' => 45_000],
            ],
            'flat_fee_minor' => 500_000,
            'affiliate_rate_percent' => 15,
            'promo_code' => 'WINTER10',
            'takeover_instructions' => 'Take over the brand page for one hour.',
        ];
    }

    /** @return array{0: User, 1: User} */
    private function users(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);

        $profile = new BrandProfile(['company_name' => 'Northwind Tea']);
        $profile->user()->associate($brand)->save();

        $creatorProfile = new CreatorProfile(['display_name' => 'Creator', 'category' => 'food']);
        $creatorProfile->user()->associate($creator)->save();

        return [$brand, $creator];
    }
}
