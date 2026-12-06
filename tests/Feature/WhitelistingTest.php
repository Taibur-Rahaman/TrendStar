<?php

namespace Tests\Feature;

use App\Domain\Whitelisting\WhitelistingService;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class WhitelistingTest extends TestCase
{
    use RefreshDatabase;

    public function test_requesting_a_30_day_licence_costs_forty_percent_of_the_deal_base(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator, 1_000_000);

        $license = (new WhitelistingService)->request($deal, 'instagram', 30, false);

        $this->assertSame(400_000, $license->fee_minor);
        $this->assertSame('requested', $license->status);
        $this->assertSame('instagram', $license->platform);
        $this->assertSame(30, $license->duration_days);
        $this->assertFalse($license->is_exclusive);
        $this->assertNull($license->activated_at);
        $this->assertNull($license->expires_at);
        $this->assertSame($deal->id, $license->deal_id);
    }

    public function test_a_60_day_licence_costs_twice_the_30_day_fee_and_bad_inputs_are_rejected(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator, 1_000_000);
        $service = new WhitelistingService;

        $sixty = $service->request($deal, 'facebook', 60, true);

        $this->assertSame(800_000, $sixty->fee_minor);
        $this->assertTrue($sixty->is_exclusive);
        $this->assertSame(400_000, $service->feeFor(1_000_000, 30));
        $this->assertSame(800_000, $service->feeFor(1_000_000, 60));

        $this->expectException(InvalidArgumentException::class);
        $service->request($deal, 'instagram', 90);
    }

    public function test_activation_is_one_click_and_expiry_is_activation_plus_duration(): void
    {
        [$brand, $creator] = $this->users();
        $deal = $this->deal($brand, $creator, 500_000);
        $service = new WhitelistingService;
        $license = $service->request($deal, 'tiktok', 30, false);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));
        $activated = $service->activate($license);

        $this->assertSame('active', $activated->status);
        $this->assertTrue($activated->isActive());
        $this->assertEquals(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'), $activated->activated_at);
        $this->assertEquals(CarbonImmutable::parse('2027-01-05 10:00:00', 'UTC'), $activated->expires_at);
        // The fee is part of the deal amount, so the 30% cut applies to it.
        $this->assertSame(200_000, $activated->fee_minor);
        $this->assertSame(500_000, $deal->amount_minor);
    }

    /** @return array{User, User} */
    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }

    private function deal(User $brand, User $creator, int $amountMinor): Deal
    {
        return Deal::create([
            'reference' => 'TS-'.random_int(10000, 99999),
            'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => $amountMinor,
        ]);
    }
}
