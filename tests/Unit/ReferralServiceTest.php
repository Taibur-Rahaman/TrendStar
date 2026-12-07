<?php

namespace Tests\Unit;

use App\Domain\Referral\ReferralService;
use InvalidArgumentException;
use Tests\TestCase;

class ReferralServiceTest extends TestCase
{
    private ReferralService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ReferralService;
    }

    public function test_decay_schedule_runs_10_9_down_to_1_then_1_for_life(): void
    {
        $expected = [1000, 900, 800, 700, 600, 500, 400, 300, 200, 100, 100];

        foreach ($expected as $index => $bps) {
            $this->assertSame($bps, $this->service->decayRateBps($index + 1), 'deal '.($index + 1));
        }
    }

    public function test_deal_1_splits_the_cap_5_and_5(): void
    {
        $split = $this->service->split(1_000_000, 1, true, true);

        $this->assertSame(500, $split->firstBps);
        $this->assertSame(500, $split->positionBps);
        $this->assertSame(50_000, $split->firstMinor);
        $this->assertSame(50_000, $split->positionMinor);
        $this->assertSame(100_000, $split->totalMinor());
        $this->assertSame(0, $split->platformRetainedMinor());
    }

    public function test_deal_2_splits_the_cap_4_5_and_5_5(): void
    {
        $split = $this->service->split(1_000_000, 2, true, true);

        $this->assertSame(450, $split->firstBps);
        $this->assertSame(550, $split->positionBps);
        $this->assertSame(45_000, $split->firstMinor);
        $this->assertSame(55_000, $split->positionMinor);
        $this->assertSame(100_000, $split->totalMinor());
    }

    public function test_deal_10_and_beyond_split_0_5_and_9_5(): void
    {
        foreach ([10, 11, 25] as $dealNumber) {
            $split = $this->service->split(1_000_000, $dealNumber, true, true);

            $this->assertSame(50, $split->firstBps, "deal $dealNumber");
            $this->assertSame(950, $split->positionBps, "deal $dealNumber");
            $this->assertSame(5_000, $split->firstMinor, "deal $dealNumber");
            $this->assertSame(95_000, $split->positionMinor, "deal $dealNumber");
            $this->assertSame(100_000, $split->totalMinor(), "deal $dealNumber");
        }
    }

    public function test_absent_position_holder_keeps_their_share_as_platform_profit(): void
    {
        $split = $this->service->split(1_000_000, 1, true, false);

        $this->assertSame(50_000, $split->firstMinor);
        $this->assertSame(0, $split->positionMinor);
        $this->assertSame(50_000, $split->platformRetainedMinor());
    }

    public function test_absent_first_referrer_keeps_their_share_as_platform_profit(): void
    {
        $split = $this->service->split(1_000_000, 1, false, true);

        $this->assertSame(0, $split->firstMinor);
        $this->assertSame(50_000, $split->positionMinor);
        $this->assertSame(50_000, $split->platformRetainedMinor());
    }

    public function test_no_tiers_means_no_referral_and_full_cap_retained(): void
    {
        $split = $this->service->split(1_000_000, 1, false, false);

        $this->assertSame(0, $split->totalMinor());
        $this->assertSame(100_000, $split->platformRetainedMinor());
    }

    public function test_rounding_on_an_odd_amount_is_half_up(): void
    {
        // ৳4,687.55 deal 1: cap ৳468.76, first ৳234.38 + position ৳234.38.
        $split = $this->service->split(468_755, 1, true, true);

        $this->assertSame(46_876, $split->capMinor);
        $this->assertSame(23_438, $split->firstMinor);
        $this->assertSame(23_438, $split->positionMinor);
        $this->assertSame(46_876, $split->totalMinor());
    }

    public function test_invalid_input_is_rejected(): void
    {
        try {
            $this->service->split(-1, 1, true, true);
            $this->fail('A negative amount was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        try {
            $this->service->decayRateBps(0);
            $this->fail('Deal number 0 was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_identity_hash_is_deterministic_and_sensitive_to_each_part(): void
    {
        $hash = ReferralService::identityHash(7, '+8801712345678', 'Rahim Uddin');

        $this->assertSame($hash, ReferralService::identityHash(7, '+8801712345678', '  rahim   uddin '));
        $this->assertNotSame($hash, ReferralService::identityHash(7, '+8801712345679', 'Rahim Uddin'));
        $this->assertNotSame($hash, ReferralService::identityHash(7, '+8801712345678', 'Karim Uddin'));
        $this->assertNotSame($hash, ReferralService::identityHash(8, '+8801712345678', 'Rahim Uddin'));
        $this->assertSame(64, strlen($hash));
    }

    public function test_code_format_is_ts_name_4_digits_and_share_link_carries_it(): void
    {
        $code = $this->service->generateCode('Rahim Uddin');

        $this->assertMatchesRegularExpression('/^TS-[A-Z]+-\d{4}$/', $code);
        $this->assertStringStartsWith('TS-RAHIM-', $code);
        $this->assertStringEndsWith('/'.$code, $this->service->shareLink($code));
        $this->assertStringNotContainsString('/r/', $this->service->shareLink($code));
    }
}
