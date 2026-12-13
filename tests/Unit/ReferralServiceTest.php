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

    public function test_first_rate_is_10_percent_on_deal_1_then_1_percent_flat_for_life(): void
    {
        $this->assertSame(1000, $this->service->firstRateBps(1));

        foreach ([2, 3, 9, 10, 11, 25, 100] as $dealNumber) {
            $this->assertSame(100, $this->service->firstRateBps($dealNumber), "deal $dealNumber");
        }

        $this->assertSame(1000, $this->service->positionRateBps());
    }

    public function test_config_carries_the_ws6_model_and_no_decay_keys(): void
    {
        $this->assertSame(2000, (int) config('referral.cap_bps'));
        $this->assertSame(1000, (int) config('referral.first_deal_bps'));
        $this->assertSame(100, (int) config('referral.later_deal_bps'));
        $this->assertSame(1000, (int) config('referral.position_bps'));
        // Folded into the first deal's 10%: exactly 0, not payable.
        $this->assertSame(0, (int) config('referral.enrollment_bonus_minor'));
        $this->assertNull(config('referral.decay_start_bps'));
        $this->assertNull(config('referral.decay_step_bps'));
        $this->assertNull(config('referral.decay_floor_bps'));

        // trendstar.php mirror.
        $this->assertSame(2000, (int) config('trendstar.referral.total_cap_bps'));
        $this->assertSame(1000, (int) config('trendstar.referral.first_deal_bps'));
        $this->assertSame(100, (int) config('trendstar.referral.later_deal_bps'));
        $this->assertSame(1000, (int) config('trendstar.referral.position_bps'));
        $this->assertNull(config('trendstar.referral.decay_floor_bps'));
        $this->assertNull(config('trendstar.referral.first_share'));

        $split = ReferralService::fromConfig()->split(1_000_000, 1, true, true);
        $this->assertSame(200_000, $split->totalMinor());
    }

    public function test_deal_1_splits_10_and_10_under_the_20_percent_cap(): void
    {
        $split = $this->service->split(1_000_000, 1, true, true);

        $this->assertSame(1000, $split->firstBps);
        $this->assertSame(1000, $split->positionBps);
        $this->assertSame(2000, $split->totalBps);
        $this->assertSame(200_000, $split->capMinor);
        $this->assertSame(100_000, $split->firstMinor);
        $this->assertSame(100_000, $split->positionMinor);
        $this->assertSame(200_000, $split->totalMinor());
        $this->assertSame(0, $split->platformRetainedMinor());
    }

    public function test_deal_2_and_beyond_split_1_and_10(): void
    {
        foreach ([2, 3, 10, 11, 25] as $dealNumber) {
            $split = $this->service->split(1_000_000, $dealNumber, true, true);

            $this->assertSame(100, $split->firstBps, "deal $dealNumber");
            $this->assertSame(1000, $split->positionBps, "deal $dealNumber");
            $this->assertSame(1100, $split->totalBps, "deal $dealNumber");
            $this->assertSame(10_000, $split->firstMinor, "deal $dealNumber");
            $this->assertSame(100_000, $split->positionMinor, "deal $dealNumber");
            $this->assertSame(110_000, $split->totalMinor(), "deal $dealNumber");
            $this->assertSame(90_000, $split->platformRetainedMinor(), "deal $dealNumber");
        }
    }

    public function test_absent_position_holder_share_stays_platform_profit(): void
    {
        $deal1 = $this->service->split(1_000_000, 1, true, false);
        $this->assertSame(1000, $deal1->firstBps);
        $this->assertSame(0, $deal1->positionBps);
        $this->assertSame(100_000, $deal1->firstMinor);
        $this->assertSame(0, $deal1->positionMinor);
        $this->assertSame(100_000, $deal1->platformRetainedMinor());

        $deal2 = $this->service->split(1_000_000, 2, true, false);
        $this->assertSame(10_000, $deal2->firstMinor);
        $this->assertSame(0, $deal2->positionMinor);
        $this->assertSame(190_000, $deal2->platformRetainedMinor());
    }

    public function test_absent_first_referrer_share_stays_platform_profit(): void
    {
        $deal1 = $this->service->split(1_000_000, 1, false, true);
        $this->assertSame(0, $deal1->firstBps);
        $this->assertSame(1000, $deal1->positionBps);
        $this->assertSame(0, $deal1->firstMinor);
        $this->assertSame(100_000, $deal1->positionMinor);
        $this->assertSame(100_000, $deal1->platformRetainedMinor());

        $deal2 = $this->service->split(1_000_000, 2, false, true);
        $this->assertSame(0, $deal2->firstMinor);
        $this->assertSame(100_000, $deal2->positionMinor);
        $this->assertSame(100_000, $deal2->platformRetainedMinor());
    }

    public function test_no_tiers_means_no_referral_and_full_cap_retained(): void
    {
        foreach ([1, 2] as $dealNumber) {
            $split = $this->service->split(1_000_000, $dealNumber, false, false);

            $this->assertSame(0, $split->totalBps, "deal $dealNumber");
            $this->assertSame(0, $split->totalMinor(), "deal $dealNumber");
            $this->assertSame(200_000, $split->platformRetainedMinor(), "deal $dealNumber");
        }
    }

    public function test_lowered_cap_allocates_the_first_tier_first(): void
    {
        // Cap 8%: the first tier takes the whole cap on deal 1.
        $split = (new ReferralService(capBps: 800))->split(10_000, 1, true, true);
        $this->assertSame(800, $split->firstBps);
        $this->assertSame(0, $split->positionBps);
        $this->assertSame(800, $split->totalBps);
        $this->assertSame(800, $split->capMinor);
        $this->assertSame(800, $split->firstMinor);
        $this->assertSame(0, $split->positionMinor);
        $this->assertSame(0, $split->platformRetainedMinor());

        // Cap 15% on deal 1: first 10%, position only the remaining 5%.
        $split = (new ReferralService(capBps: 1500))->split(1_000_000, 1, true, true);
        $this->assertSame(100_000, $split->firstMinor);
        $this->assertSame(50_000, $split->positionMinor);
        $this->assertSame(150_000, $split->totalMinor());

        // Cap 5% on deal 2: first 1%, position the remaining 4%.
        $split = (new ReferralService(capBps: 500))->split(1_000_000, 2, true, true);
        $this->assertSame(10_000, $split->firstMinor);
        $this->assertSame(40_000, $split->positionMinor);

        // Absent first tier under a lowered cap: position is still
        // capped, and the absent share is not reallocated beyond it.
        $split = (new ReferralService(capBps: 800))->split(10_000, 1, false, true);
        $this->assertSame(0, $split->firstMinor);
        $this->assertSame(800, $split->positionMinor);
    }

    public function test_rounding_on_an_odd_amount_is_half_up_and_clamped_to_the_cap(): void
    {
        // 468,755 minor, deal 1: cap 93,751; each tier rounds half-up to
        // 46,876, so the position tier is clamped to 46,875 and the
        // total never exceeds the cap.
        $split = $this->service->split(468_755, 1, true, true);

        $this->assertSame(93_751, $split->capMinor);
        $this->assertSame(46_876, $split->firstMinor);
        $this->assertSame(46_875, $split->positionMinor);
        $this->assertSame(93_751, $split->totalMinor());
        $this->assertSame(0, $split->platformRetainedMinor());
    }

    public function test_tiny_amounts_never_exceed_the_cap_or_go_negative(): void
    {
        // 5 minor, deal 1: cap rounds to 1, first tier rounds to 1,
        // position is clamped to 0.
        $split = $this->service->split(5, 1, true, true);
        $this->assertSame(1, $split->capMinor);
        $this->assertSame(1, $split->firstMinor);
        $this->assertSame(0, $split->positionMinor);
        $this->assertSame(0, $split->platformRetainedMinor());

        // 3 minor, deal 1: cap 1, both tiers round to 0, 1 retained.
        $split = $this->service->split(3, 1, true, true);
        $this->assertSame(1, $split->capMinor);
        $this->assertSame(0, $split->totalMinor());
        $this->assertSame(1, $split->platformRetainedMinor());

        foreach (range(0, 50) as $amount) {
            foreach ([1, 2] as $dealNumber) {
                $split = $this->service->split($amount, $dealNumber, true, true);
                $this->assertLessThanOrEqual($split->capMinor, $split->totalMinor(), "amount $amount deal $dealNumber");
                $this->assertGreaterThanOrEqual(0, $split->platformRetainedMinor(), "amount $amount deal $dealNumber");
            }
        }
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
            $this->service->firstRateBps(0);
            $this->fail('Deal number 0 was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Deal number is validated even with no first tier present.
        try {
            $this->service->split(1_000_000, 0, false, true);
            $this->fail('Deal number 0 was accepted without a first tier.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_constructor_bps_are_validated(): void
    {
        foreach (['capBps', 'firstDealBps', 'laterDealBps', 'positionBps'] as $param) {
            foreach ([-1, 10001] as $bad) {
                try {
                    new ReferralService(...[$param => $bad]);
                    $this->fail("$param=$bad was accepted.");
                } catch (InvalidArgumentException) {
                    $this->assertTrue(true);
                }
            }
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
