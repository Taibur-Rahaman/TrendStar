<?php

namespace Tests\Feature;

use App\Domain\TriplePay\AffiliateTracker;
use App\Domain\TriplePay\OrderHistoryPresenter;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\PromoCode;
use App\Models\TriplePayEarning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TriplePayTest extends TestCase
{
    use RefreshDatabase;

    public function test_reissuing_a_code_returns_the_existing_code(): void
    {
        [$brand, $creator, $campaign] = $this->makeSetup();

        $tracker = AffiliateTracker::fromConfig();
        $first = $tracker->issueCode($creator->id, $campaign->id);
        $second = $tracker->issueCode($creator->id, $campaign->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->code, $second->code);
        $this->assertSame(1, PromoCode::count());
        $this->assertSame(1000, $first->commission_bps);
        $this->assertTrue($first->is_active);
        $this->assertStringStartsWith('TS-', $first->code);
    }

    public function test_a_sale_ledgers_commission_at_the_default_ten_percent(): void
    {
        [$brand, $creator, $campaign] = $this->makeSetup();

        $tracker = AffiliateTracker::fromConfig();
        $code = $tracker->issueCode($creator->id, $campaign->id);
        $sale = $tracker->recordSale($code, 100_000, 'ORDER-1');

        $this->assertSame(10_000, $sale->commission_minor);
        $this->assertSame(100_000, $sale->sale_minor);
        $this->assertSame('ORDER-1', $sale->order_reference);
        $this->assertSame(1, TriplePayEarning::count());

        $earning = TriplePayEarning::first();
        $this->assertSame('commission', $earning->kind);
        $this->assertSame(10_000, $earning->amount_minor);
        $this->assertSame($creator->id, $earning->creator_user_id);
        $this->assertSame($sale->id, $earning->affiliate_sale_id);
    }

    public function test_order_history_never_contains_the_promo_code(): void
    {
        [$brand, $creator, $campaign] = $this->makeSetup();

        $deal = Deal::create([
            'reference' => 'TS-20418', 'campaign_id' => $campaign->id,
            'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 250_000,
        ]);

        $code = AffiliateTracker::fromConfig()->issueCode($creator->id, $campaign->id);
        $presented = OrderHistoryPresenter::present($deal->fresh());
        $history = OrderHistoryPresenter::forBrand($brand->id);

        $this->assertStringNotContainsString($code->code, json_encode($presented));
        $this->assertStringNotContainsString($code->code, json_encode($history));
        $this->assertArrayNotHasKey('promo_code', $presented);
        $this->assertArrayNotHasKey('code', $presented);
        $this->assertSame(250_000, $presented['amount_minor']);
        $this->assertSame('TS-20418', $presented['reference']);
        $this->assertCount(1, $history);
        $this->assertSame('awaiting_escrow', $presented['status']);
    }

    /** @return array{User, User, Campaign} */
    private function makeSetup(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $campaign = new Campaign([
            'title' => 'Launch', 'category' => 'beauty',
            'budget_min_minor' => 100_000, 'budget_max_minor' => 500_000, 'status' => 'open',
        ]);
        $campaign->owner()->associate($brand)->save();

        return [$brand, $creator, $campaign];
    }
}
