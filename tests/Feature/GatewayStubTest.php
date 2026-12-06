<?php

namespace Tests\Feature;

use App\Domain\Payments\AamarPayGateway;
use App\Domain\Payments\PayStationGateway;
use App\Domain\Payments\SslCommerzGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/** Gateway stubs: record + route only, never live money. */
class GatewayStubTest extends TestCase
{
    use RefreshDatabase;

    public function test_paystation_is_the_primary_international_gateway(): void
    {
        $gateway = new PayStationGateway(['enabled' => true, 'sandbox' => true, 'merchant_id' => 'M1', 'password' => 'secret']);

        $this->assertSame('PayStation', $gateway->name());
        $this->assertTrue($gateway->supportsInternationalCards());
    }

    public function test_sslcommerz_and_aamarpay_are_backup_international_gateways(): void
    {
        $this->assertSame('SSLCommerz', (new SslCommerzGateway)->name());
        $this->assertTrue((new SslCommerzGateway)->supportsInternationalCards());
        $this->assertSame('aamarPay', (new AamarPayGateway)->name());
        $this->assertTrue((new AamarPayGateway)->supportsInternationalCards());
    }

    public function test_unconfigured_or_disabled_gateway_refuses(): void
    {
        try {
            (new PayStationGateway(['enabled' => true, 'sandbox' => true]))->charge(100_000, 'BDT');
            $this->fail('Unconfigured gateway should refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not configured', $e->getMessage());
        }

        try {
            (new PayStationGateway(['enabled' => false, 'merchant_id' => 'M1', 'password' => 'secret']))->charge(100_000, 'BDT');
            $this->fail('Disabled gateway should refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
    }

    public function test_configured_sandbox_gateway_returns_a_sandbox_reference(): void
    {
        $result = (new PayStationGateway(['enabled' => true, 'sandbox' => true, 'merchant_id' => 'M1', 'password' => 'secret']))
            ->charge(100_000, 'BDT');

        $this->assertSame('sandbox', $result['status']);
        $this->assertSame('PayStation', $result['gateway']);
        $this->assertStringStartsWith('sandbox-', $result['reference']);
        $this->assertTrue($result['sandbox']);
    }

    public function test_zero_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PayStationGateway(['enabled' => true, 'merchant_id' => 'M1', 'password' => 'secret']))->charge(0, 'BDT');
    }
}
