<?php

namespace App\Domain\LaneI;

use App\Domain\Deals\DealTimeline;
use App\Models\LiveAffiliateSale;
use App\Models\LiveSession;
use InvalidArgumentException;

/**
 * Affiliate sales on a live session (promo code / link).
 *
 * Commission is the sale amount at the session rate — the session rate when
 * set, otherwise the lane default of 10% (assumption, not a plan rule).
 * The commission is subject to the same 30% TrendStar cut as any deal
 * amount, so creator net = commission minus the cut. The payout is held
 * 7 days from the sale.
 */
final class LiveAffiliateService
{
    public function recordSale(LiveSession $session, int $saleAmountMinor, ?string $orderReference = null): LiveAffiliateSale
    {
        if ($saleAmountMinor <= 0) {
            throw new InvalidArgumentException('Sale amount must be positive.');
        }
        if (! in_array($session->status, ['live', 'completed'], true)) {
            throw new InvalidArgumentException('Affiliate sales can only be recorded for a live or completed session.');
        }

        $rate = $session->affiliateRate();
        $commission = intdiv($saleAmountMinor * $rate + 50, 100);
        $cut = LaneIPayoutSplit::platformCutOf($commission);

        $sale = new LiveAffiliateSale;
        $sale->forceFill([
            'live_session_id' => $session->id,
            'creator_user_id' => $session->creator_user_id,
            'sale_amount_minor' => $saleAmountMinor,
            'order_reference' => $orderReference,
            'rate_percent' => $rate,
            'commission_minor' => $commission,
            'platform_cut_minor' => $cut,
            'creator_net_minor' => $commission - $cut,
            'currency' => $session->currency,
            'payout_release_at' => DealTimeline::payoutReleaseAt(now()),
            'status' => 'in_hold',
        ])->save();

        return $sale->fresh();
    }

    /**
     * What the creator (and anyone the creator shares it with) may see:
     * final amounts only. The promo code is never part of a summary — it
     * lives only on the live session and is never returned here.
     */
    public static function publicSummary(LiveAffiliateSale $sale): array
    {
        return [
            'sale_amount_minor' => $sale->sale_amount_minor,
            'rate_percent' => $sale->rate_percent,
            'commission_minor' => $sale->commission_minor,
            'platform_cut_minor' => $sale->platform_cut_minor,
            'creator_net_minor' => $sale->creator_net_minor,
            'currency' => $sale->currency,
            'payout_release_at' => $sale->payout_release_at?->toIso8601String(),
            'status' => $sale->status,
        ];
    }
}
