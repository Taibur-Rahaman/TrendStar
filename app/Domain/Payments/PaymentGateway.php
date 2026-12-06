<?php

namespace App\Domain\Payments;

/**
 * Sandbox stub contract for payment gateways. Stubs refuse when the
 * gateway is disabled or unconfigured, and return a sandbox reference
 * when configured — they never move live money.
 */
interface PaymentGateway
{
    public function name(): string;

    public function supportsInternationalCards(): bool;

    /**
     * @return array{reference: string, status: string, gateway: string, sandbox: bool}
     */
    public function charge(int $amountMinor, string $currency, array $options = []): array;
}
