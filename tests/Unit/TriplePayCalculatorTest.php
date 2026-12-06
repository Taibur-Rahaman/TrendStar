<?php

namespace Tests\Unit;

use App\Domain\TriplePay\TriplePayCalculator;
use InvalidArgumentException;
use Tests\TestCase;

class TriplePayCalculatorTest extends TestCase
{
    private function calculator(): TriplePayCalculator
    {
        return new TriplePayCalculator(defaultCommissionBps: 1000, viewRateMinorPerThousand: 1000);
    }

    public function test_flat_fee_is_returned_as_is(): void
    {
        $this->assertSame(500_000, $this->calculator()->flat(500_000));
        $this->assertSame(0, $this->calculator()->flat(0));
        $this->assertSame(1, $this->calculator()->flat(1));

        $this->expectException(InvalidArgumentException::class);
        $this->calculator()->flat(-1);
    }

    public function test_view_pay_is_prorata_per_view(): void
    {
        $calculator = $this->calculator();

        // 999 views pay 999 minor at 1,000 minor / 1,000 views — never 0.
        $this->assertSame(999, $calculator->viewPay(999));
        $this->assertSame(1000, $calculator->viewPay(1000));
        $this->assertSame(2500, $calculator->viewPay(2500));
        $this->assertSame(0, $calculator->viewPay(0));
        $this->assertSame(12345, $calculator->viewPay(12345));
    }

    public function test_view_pay_honours_a_custom_rate(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(1000, $calculator->viewPay(2000, 500));
        $this->assertSame(499, $calculator->viewPay(999, 500));
        $this->assertSame(0, $calculator->viewPay(0, 500));
    }

    public function test_commission_defaults_to_ten_percent(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(10_000, $calculator->commission(100_000));
        $this->assertSame(0, $calculator->commission(0));
        $this->assertSame(1, $calculator->commission(10));
    }

    public function test_commission_honours_custom_bps(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(5000, $calculator->commission(100_000, 500));
        $this->assertSame(25_000, $calculator->commission(100_000, 2500));
        $this->assertSame(0, $calculator->commission(100_000, 0));
    }

    public function test_total_combines_all_three_legs(): void
    {
        $breakdown = $this->calculator()->total(10_000, 2000, 50_000);

        $this->assertSame(10_000, $breakdown['flat_minor']);
        $this->assertSame(2000, $breakdown['views_minor']);
        $this->assertSame(5000, $breakdown['commission_minor']);
        $this->assertSame(17_000, $breakdown['total_minor']);
        $this->assertSame(10_000, $this->calculator()->total(10_000, 0, 0)['total_minor']);
    }
}
