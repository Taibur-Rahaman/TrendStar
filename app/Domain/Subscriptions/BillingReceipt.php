<?php

namespace App\Domain\Subscriptions;

/** What a gateway charge returned. Stub receipts carry a "stub-…" reference and live=false. */
final class BillingReceipt
{
    public function __construct(
        public readonly string $reference,
        public readonly bool $live,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly array $meta = [],
    ) {}
}
