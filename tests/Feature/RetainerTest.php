<?php

namespace Tests\Feature;

use App\Domain\Retainers\RetainerService;
use App\Models\Deal;
use App\Models\RetainerBilling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RetainerTest extends TestCase
{
    use RefreshDatabase;

    public function test_retainer_defaults_and_exclusive_category_conflict(): void
    {
        [$brand, $creator] = $this->users();
        $service = new RetainerService;

        $retainer = $service->create($brand->id, $creator->id, 'beauty', 6, 500_000);

        $this->assertSame(['2 Reels', '1 Story'], $retainer->deliverables);
        $this->assertSame('active', $retainer->status);
        $this->assertTrue($retainer->is_exclusive);
        $this->assertSame(6, $retainer->duration_months);
        $this->assertEquals(CarbonImmutable::today()->addMonths(6), $retainer->ends_at);
        $this->assertSame(500_000, $retainer->monthly_amount_minor);

        // A competing exclusive retainer in the same category is rejected.
        $this->expectException(InvalidArgumentException::class);
        $service->create($brand->id, $creator->id, 'beauty', 3, 400_000);
    }

    public function test_bill_month_is_idempotent_and_creates_a_retainer_month_deal(): void
    {
        [$brand, $creator] = $this->users();
        $service = new RetainerService;
        $retainer = $service->create($brand->id, $creator->id, 'food', 12, 750_000);

        $first = $service->billMonth($retainer, CarbonImmutable::parse('2026-12-06'));
        $second = $service->billMonth($retainer, CarbonImmutable::parse('2026-12-20'));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, RetainerBilling::count());
        $this->assertSame(1, Deal::count());
        $this->assertSame(750_000, $first->amount_minor);
        $this->assertSame('2026-12-01', $first->period_start->format('Y-m-d'));
        $this->assertSame('2026-12-31', $first->period_end->format('Y-m-d'));

        $deal = $first->deal;
        $this->assertSame('retainer_month', $deal->source);
        $this->assertSame('awaiting_escrow', $deal->status);
        $this->assertSame($retainer->id, $deal->retainer_id);
        $this->assertSame(750_000, $deal->amount_minor);
        $this->assertSame($creator->id, $deal->creator_user_id);

        // A different month bills again, as a second deal.
        $january = $service->billMonth($retainer, CarbonImmutable::parse('2027-01-06'));
        $this->assertNotSame($first->id, $january->id);
        $this->assertSame(2, RetainerBilling::count());
        $this->assertSame(2, Deal::count());
    }

    /** @return array{User, User} */
    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }
}
