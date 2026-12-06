<?php

namespace App\Domain\Payments;

/**
 * SSLCommerz — local (bKash / Nagad / cards) + backup international
 * rail (Route 1-B). Sandbox stub only; refuses when unconfigured.
 */
final class SslCommerzGateway extends SandboxGatewayStub
{
    public static function fromConfig(): self
    {
        return new self(config('payments.gateways.sslcommerz', []));
    }

    public function name(): string
    {
        return 'SSLCommerz';
    }

    public function supportsInternationalCards(): bool
    {
        return true;
    }

    protected function configured(): bool
    {
        return ! empty($this->config['store_id']) && ! empty($this->config['store_password']);
    }
}
