<?php

namespace App\Domain\Subscriptions;

use Illuminate\Support\Str;

/**
 * Billing stub. No network, no charge, no live money: every charge returns
 * a "stub-…" reference with live=false. A real Merchant of Record gateway
 * (Paddle / Polar) must implement BillingGateway before any live billing.
 */
final class NullBillingGateway implements BillingGateway
{
    public function charge(int $amountMinor, string $currency, array $meta = []): BillingReceipt
    {
        return new BillingReceipt(
            reference: 'stub-'.Str::random(16),
            live: false,
            amountMinor: $amountMinor,
            currency: $currency,
            meta: $meta,
        );
    }

    public function isLive(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'stub';
    }
}
