<?php

namespace App\Domain\Subscriptions;

/**
 * What a gateway charge returned. Stub receipts carry a "stub-…" reference
 * and live=false.
 *
 * $succeeded is the explicit success/failure signal (WS-3 G1 groundwork):
 * it defaults to true so the stub's behaviour is unchanged, and a real
 * gateway (Paddle / Polar) must set it false — with $failureReason — when
 * a charge does not go through. SubscriptionService never creates,
 * extends, or activates a subscription on a failed receipt.
 */
final class BillingReceipt
{
    public function __construct(
        public readonly string $reference,
        public readonly bool $live,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly array $meta = [],
        public readonly bool $succeeded = true,
        public readonly ?string $failureReason = null,
    ) {}
}
