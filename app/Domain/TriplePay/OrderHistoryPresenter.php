<?php

namespace App\Domain\TriplePay;

use App\Models\Deal;

/**
 * The single shaper of order history. Promo codes NEVER appear here —
 * only the final amount. Any new order-history surface must go through
 * this presenter so a code can never leak into a brand's order list.
 */
final class OrderHistoryPresenter
{
    /**
     * @return array{reference:string,title:string,amount_minor:int,currency:string,status:string}
     */
    public static function present(Deal $deal): array
    {
        return [
            'reference' => $deal->reference,
            'title' => $deal->title,
            'amount_minor' => $deal->amount_minor,
            'currency' => $deal->currency,
            'status' => $deal->status,
        ];
    }

    /** @return array<int, array{reference:string,title:string,amount_minor:int,currency:string,status:string}> */
    public static function forBrand(int $brandUserId): array
    {
        return Deal::query()
            ->where('brand_user_id', $brandUserId)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Deal $deal) => self::present($deal))
            ->all();
    }
}
