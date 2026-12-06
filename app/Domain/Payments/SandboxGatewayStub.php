<?php

namespace App\Domain\Payments;

use InvalidArgumentException;
use RuntimeException;

/**
 * Shared sandbox-stub behaviour: zero/negative amounts rejected,
 * disabled or unconfigured gateways refuse, configured gateways return
 * a sandbox reference. No live charge is ever attempted.
 */
abstract class SandboxGatewayStub implements PaymentGateway
{
    public function __construct(protected readonly array $config = []) {}

    public function charge(int $amountMinor, string $currency, array $options = []): array
    {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Charge amount must be greater than zero.');
        }

        if (! ($this->config['enabled'] ?? false)) {
            throw new RuntimeException("{$this->name()} is disabled. Enable it in .env first.");
        }

        if (! $this->configured()) {
            throw new RuntimeException("{$this->name()} is not configured. Set its credentials in .env first.");
        }

        return [
            'reference' => 'sandbox-'.strtolower(str_replace(' ', '-', $this->name())).'-'.uniqid(),
            'status' => 'sandbox',
            'gateway' => $this->name(),
            'sandbox' => (bool) ($this->config['sandbox'] ?? true),
        ];
    }

    abstract protected function configured(): bool;
}
