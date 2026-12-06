<?php

namespace Tests\Unit;

use App\Domain\Ladder\CreatorLadder;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatorLadderTest extends TestCase
{
    use RefreshDatabase;

    private function profile(array $overrides = []): CreatorProfile
    {
        $user = User::create(['name' => 'Creator', 'email' => uniqid('c').'@example.com', 'password' => 'secret123A']);

        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Creator',
            'category' => 'beauty',
            'completed_deals' => 0,
            'trend_score' => 0,
            'on_time_delivery_bps' => 10000,
            'rating' => 0,
            'ladder_level' => 'seed',
        ], $overrides));
        $profile->user()->associate($user)->save();

        return $profile;
    }

    public function test_new_creator_starts_at_seed(): void
    {
        $profile = $this->profile();

        $this->assertSame('seed', $profile->ladder_level);
        $this->assertSame('seed', CreatorLadder::evaluate($profile));
        $this->assertSame(['seed', 'rising', 'star', 'ambassador'], CreatorLadder::LEVELS);
    }

    public function test_thresholds_promote_step_by_step(): void
    {
        $rising = $this->profile(['completed_deals' => 3, 'trend_score' => 40, 'on_time_delivery_bps' => 9000, 'rating' => 4.0]);
        $star = $this->profile(['completed_deals' => 10, 'trend_score' => 60, 'on_time_delivery_bps' => 9500, 'rating' => 4.5]);
        $ambassador = $this->profile(['completed_deals' => 25, 'trend_score' => 80, 'on_time_delivery_bps' => 9800, 'rating' => 4.8]);

        $this->assertSame('rising', CreatorLadder::evaluate($rising));
        $this->assertSame('star', CreatorLadder::evaluate($star));
        $this->assertSame('ambassador', CreatorLadder::evaluate($ambassador));
    }

    public function test_one_missing_threshold_blocks_promotion(): void
    {
        // 25 deals, but a low TrendScore: stays Seed.
        $lowScore = $this->profile(['completed_deals' => 25, 'trend_score' => 10, 'on_time_delivery_bps' => 10000, 'rating' => 5.0]);
        // Rising numbers, but one late delivery too many.
        $late = $this->profile(['completed_deals' => 3, 'trend_score' => 40, 'on_time_delivery_bps' => 8999, 'rating' => 4.0]);
        // Star numbers, but a 4.4 rating.
        $lowRating = $this->profile(['completed_deals' => 10, 'trend_score' => 60, 'on_time_delivery_bps' => 9500, 'rating' => 4.4]);

        $this->assertSame('seed', CreatorLadder::evaluate($lowScore));
        $this->assertSame('seed', CreatorLadder::evaluate($late));
        $this->assertSame('rising', CreatorLadder::evaluate($lowRating));
    }

    public function test_followers_never_raise_the_level_and_faster_payout_is_not_a_perk(): void
    {
        // A million average views and no deals: still Seed. Followers
        // (and views) never move the ladder.
        $famous = $this->profile(['avg_views' => 1_000_000, 'completed_deals' => 0]);

        $this->assertSame('seed', CreatorLadder::evaluate($famous));

        // Perks are early campaign access + top search ONLY.
        $this->assertSame(['early_campaign_access', 'top_search'], CreatorLadder::perks());
        $this->assertNotContains('faster_payout', CreatorLadder::perks());
        $this->assertFalse(config('trendstar.ladder.faster_payout'));
        $this->assertSame(7, config('trendstar.payout_hold_days'));
    }
}
