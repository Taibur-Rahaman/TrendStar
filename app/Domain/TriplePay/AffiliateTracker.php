<?php

namespace App\Domain\TriplePay;

use App\Models\AffiliateSale;
use App\Models\Deal;
use App\Models\PromoCode;
use App\Models\TriplePayEarning;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Promo codes + affiliate sales. One code per creator per campaign:
 * re-issuing a code returns the existing one, never a second code.
 */
final class AffiliateTracker
{
    public function __construct(
        private readonly TriplePayCalculator $calculator,
    ) {}

    public static function fromConfig(): self
    {
        return new self(TriplePayCalculator::fromConfig());
    }

    public function issueCode(int $creatorUserId, int $campaignId, ?int $commissionBps = null): PromoCode
    {
        $existing = PromoCode::query()
            ->where('creator_user_id', $creatorUserId)
            ->where('campaign_id', $campaignId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        // M1 (defense in depth): never store more than 100% (10000 bps),
        // whatever the caller passed.
        $commissionBps = $commissionBps === null
            ? (int) config('trendstar.triple_pay.default_affiliate_commission_bps')
            : max(0, min(10000, $commissionBps));

        do {
            $code = 'TS-'.Str::upper(Str::random(8));
        } while (PromoCode::query()->where('code', $code)->exists());

        return PromoCode::create([
            'creator_user_id' => $creatorUserId,
            'campaign_id' => $campaignId,
            'code' => $code,
            'commission_bps' => $commissionBps,
            'is_active' => true,
        ]);
    }

    /** Record a buyer purchase through a code, and ledger the commission. */
    public function recordSale(PromoCode $code, int $saleMinor, ?string $orderReference = null): AffiliateSale
    {
        if (! $code->is_active) {
            throw new InvalidArgumentException('Promo code is not active.');
        }
        if ($saleMinor < 0) {
            throw new InvalidArgumentException('Sale amount cannot be negative.');
        }

        $commission = $this->calculator->commission($saleMinor, $code->commission_bps);

        $sale = AffiliateSale::create([
            'promo_code_id' => $code->id,
            'creator_user_id' => $code->creator_user_id,
            'campaign_id' => $code->campaign_id,
            'sale_minor' => $saleMinor,
            'commission_minor' => $commission,
            'order_reference' => $orderReference,
        ]);

        TriplePayEarning::create([
            'creator_user_id' => $code->creator_user_id,
            'promo_code_id' => $code->id,
            'affiliate_sale_id' => $sale->id,
            'kind' => 'commission',
            'amount_minor' => $commission,
        ]);

        return $sale;
    }

    /** Ledger the flat-fee leg of Triple Pay for a deal. */
    public function recordFlatEarning(Deal $deal, int $flatMinor): TriplePayEarning
    {
        return TriplePayEarning::create([
            'deal_id' => $deal->id,
            'creator_user_id' => $deal->creator_user_id,
            'kind' => 'flat',
            'amount_minor' => $this->calculator->flat($flatMinor),
        ]);
    }

    /** Ledger the per-view leg of Triple Pay for a deal. */
    public function recordViewEarning(Deal $deal, int $views, ?int $ratePerThousandMinor = null): TriplePayEarning
    {
        return TriplePayEarning::create([
            'deal_id' => $deal->id,
            'creator_user_id' => $deal->creator_user_id,
            'kind' => 'views',
            'amount_minor' => $this->calculator->viewPay($views, $ratePerThousandMinor),
        ]);
    }
}
