<?php

namespace Tests\Unit;

use App\Domain\Money\CommissionCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Locked plan numbers: brand 0%, creator 30%, 10% back from the 2nd deal of the month. */
class CommissionCalculatorTest extends TestCase
{
    private function calc(): CommissionCalculator
    {
        return new CommissionCalculator(0, 30, 10, 2);
    }

    public function test_first_deal_of_the_month_has_no_cashback(): void
    {
        $split = $this->calc()->split(1_000_000, 1); // BDT 10,000

        $this->assertSame(1_000_000, $split->brandPaysMinor());
        $this->assertSame(0, $split->brandFeeMinor);
        $this->assertSame(300_000, $split->commissionMinor);
        $this->assertSame(0, $split->cashbackMinor);
        $this->assertSame(700_000, $split->creatorNetMinor);
        $this->assertSame(300_000, $split->platformGrossMinor);
    }

    public function test_second_deal_of_the_month_gets_ten_percent_back(): void
    {
        $split = $this->calc()->split(1_000_000, 2);

        $this->assertSame(100_000, $split->cashbackMinor);
        $this->assertSame(800_000, $split->creatorNetMinor);
        $this->assertSame(200_000, $split->platformGrossMinor);
    }

    public function test_add_ons_are_part_of_the_deal_amount(): void
    {
        // Base BDT 10,000 + usage rights BDT 2,500 = BDT 12,500, TrendStar keeps BDT 3,750
        $this->assertSame(375_000, $this->calc()->split(1_250_000, 1)->commissionMinor);
    }

    public function test_rounding_stays_in_whole_minor_units(): void
    {
        $split = $this->calc()->split(468_755, 3);

        $this->assertSame(140_627, $split->commissionMinor);
        $this->assertSame(46_876, $split->cashbackMinor);
        $this->assertSame($split->amountMinor - $split->commissionMinor + $split->cashbackMinor, $split->creatorNetMinor);
    }

    public function test_rejects_invalid_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calc()->split(1000, 0);
    }
}
