<?php

namespace App\Domain\Subscriptions;

/** Charges a subscription fee. Implemented by the stub today; a real Merchant of Record (Paddle / Polar) later. */
interface BillingGateway
{
    public function charge(int $amountMinor, string $currency, array $meta = []): BillingReceipt;

    /** True only when real money moves. The stub is never live. */
    public function isLive(): bool;

    /** Short name recorded on the payment row, e.g. "stub", "paddle". */
    public function name(): string;
}
