<?php

namespace Tests\Unit;

use App\Domain\Deals\AddonCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AddonCatalogTest extends TestCase
{
    public function test_usage_rights_add_25_and_50_percent(): void
    {
        $this->assertSame(250000, AddonCatalog::priceFor('usage_1_month', 1000000));
        $this->assertSame(500000, AddonCatalog::priceFor('usage_perpetual', 1000000));
    }

    public function test_whitelisting_defaults_to_40_percent_and_allows_30_or_50(): void
    {
        $this->assertSame(400000, AddonCatalog::priceFor('whitelisting', 1000000));
        $this->assertSame(300000, AddonCatalog::priceFor('whitelisting', 1000000, ['rate' => 30]));
        $this->assertSame(500000, AddonCatalog::priceFor('whitelisting', 1000000, ['rate' => 50]));
    }

    public function test_flat_addons_have_fixed_prices(): void
    {
        $this->assertSame(50000, AddonCatalog::priceFor('rush', 1000000));
        $this->assertSame(100000, AddonCatalog::priceFor('exclusivity', 1000000));
        $this->assertSame(10000, AddonCatalog::priceFor('extra_revision', 1000000, ['amount_minor' => 10000]));
    }

    public function test_unknown_addon_code_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AddonCatalog::priceFor('no_such_addon', 1000000);
    }
}
