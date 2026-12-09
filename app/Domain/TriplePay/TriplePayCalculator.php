<?php

namespace App\Domain\TriplePay;

use InvalidArgumentException;

/**
 * Triple Pay: a creator earns three ways on one deal.
 *   1. Flat fee — the agreed deal amount.
 *   2. Per-view pay — pro-rata per view, at the configured rate per
 *      1,000 views. 999 views pay 999 minor at 1,000 minor / 1,000
 *      views — never 0. (A view-count ingestion feed is NOT built here;
 *      the calculator takes the view count as input.)
 *   3. Promo-code commission — a share of sales made through the
 *      creator's code, default 10% (1000 bps) when the brand sets none.
 *      The plan locks no rate, so the default is a config placeholder.
 */
final class TriplePayCalculator
{
    public function __construct(
        private readonly int $defaultCommissionBps,
        private readonly int $viewRateMinorPerThousand,
    ) {
        if ($defaultCommissionBps < 0 || $defaultCommissionBps > 10000) {
            throw new InvalidArgumentException('Commission must be between 0 and 10000 bps.');
        }
        if ($viewRateMinorPerThousand < 0) {
            throw new InvalidArgumentException('View rate cannot be negative.');
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            (int) config('trendstar.triple_pay.default_affiliate_commission_bps'),
            (int) config('trendstar.triple_pay.view_rate_minor_per_thousand'),
        );
    }

    public function flat(int $flatMinor): int
    {
        if ($flatMinor < 0) {
            throw new InvalidArgumentException('Flat fee cannot be negative.');
        }

        return $flatMinor;
    }

    /** Pro-rata per view: views * rate / 1000, rounded down to the minor unit. */
    public function viewPay(int $views, ?int $ratePerThousandMinor = null): int
    {
        if ($views < 0) {
            throw new InvalidArgumentException('Views cannot be negative.');
        }

        $rate = $ratePerThousandMinor ?? $this->viewRateMinorPerThousand;

        return intdiv($views * $rate, 1000);
    }

    /** Commission on a sale, in basis points (1000 bps = 10%). Never pays more than 100% — the rate is clamped even if a stored bps is out of range. */
    public function commission(int $saleMinor, ?int $commissionBps = null): int
    {
        if ($saleMinor < 0) {
            throw new InvalidArgumentException('Sale amount cannot be negative.');
        }

        $bps = max(0, min(10000, $commissionBps ?? $this->defaultCommissionBps));

        return intdiv($saleMinor * $bps, 10000);
    }

    /**
     * @return array{flat_minor:int,views_minor:int,commission_minor:int,total_minor:int}
     */
    public function total(int $flatMinor, int $views, int $salesMinor, ?int $commissionBps = null, ?int $ratePerThousandMinor = null): array
    {
        $flat = $this->flat($flatMinor);
        $viewPay = $this->viewPay($views, $ratePerThousandMinor);
        $commission = $this->commission($salesMinor, $commissionBps);

        return [
            'flat_minor' => $flat,
            'views_minor' => $viewPay,
            'commission_minor' => $commission,
            'total_minor' => $flat + $viewPay + $commission,
        ];
    }
}
