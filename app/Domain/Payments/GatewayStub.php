<?php

namespace App\Domain\Payments;

use App\Models\Deal;
use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Gateway stub ONLY: records a succeeded Payment + fee, makes no network
 * call and moves no real money. Wiring a live gateway is a later step
 * needing live sandbox keys.
 */
final class GatewayStub
{
    public static function feePercent(string $gateway): float
    {
        return (float) (config("payments.fee_percent.{$gateway}") ?? 0);
    }

    public static function feeFor(int $amountMinor, string $gateway): int
    {
        return (int) round($amountMinor * self::feePercent($gateway) / 100);
    }

    public static function charge(Deal $deal, string $gateway): Payment
    {
        $fee = self::feeFor((int) $deal->amount_minor, $gateway);

        return Payment::create([
            'deal_id' => $deal->id,
            'user_id' => $deal->brand_user_id,
            'gateway' => $gateway,
            'reference' => 'STUB-'.Str::upper(Str::random(12)),
            'amount_minor' => (int) $deal->amount_minor,
            'fee_minor' => $fee,
            'currency' => $deal->currency ?? 'BDT',
            'status' => 'succeeded',
            'meta' => ['stub' => true, 'sandbox' => true],
        ]);
    }
}
