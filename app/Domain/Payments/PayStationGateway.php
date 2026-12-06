<?php

namespace App\Domain\Payments;

/**
 * PayStation — PRIMARY international receiving rail (already purchased).
 * Visa / Mastercard / Amex / UnionPay / JCB, settles in BDT to the
 * company bank. Sandbox stub only: purchase is NOT activation —
 * international support needs separate approval, and the live
 * international card test is owner-gated (see lane-k report).
 * Rates by package (Starter 2.25% / Elite 1.90%) are documented in
 * config/payments.php comments only, not coded as fees.
 */
final class PayStationGateway extends SandboxGatewayStub
{
    public static function fromConfig(): self
    {
        return new self(config('payments.gateways.paystation', []));
    }

    public function name(): string
    {
        return 'PayStation';
    }

    public function supportsInternationalCards(): bool
    {
        return true;
    }

    protected function configured(): bool
    {
        return ! empty($this->config['merchant_id']) && ! empty($this->config['password']);
    }
}
