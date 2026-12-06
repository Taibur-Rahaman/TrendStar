<?php

namespace App\Domain\Payments;

/**
 * aamarPay — local (bKash / Nagad / cards) + backup international
 * rail (Route 1-B). Sandbox stub only; refuses when unconfigured.
 */
final class AamarPayGateway extends SandboxGatewayStub
{
    public static function fromConfig(): self
    {
        return new self(config('payments.gateways.aamarpay', []));
    }

    public function name(): string
    {
        return 'aamarPay';
    }

    public function supportsInternationalCards(): bool
    {
        return true;
    }

    protected function configured(): bool
    {
        return ! empty($this->config['store_id']) && ! empty($this->config['signature_key']);
    }
}
