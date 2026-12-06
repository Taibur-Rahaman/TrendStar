<?php

namespace Tests\Feature;

use App\Domain\Ladder\CreatorLadder;
use App\Models\CreatorLadderHistory;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatorLadderFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_promotes_and_writes_a_history_row(): void
    {
        $profile = $this->profile(['completed_deals' => 3, 'trend_score' => 40, 'on_time_delivery_bps' => 9000, 'rating' => 4.0]);

        $history = (new CreatorLadder)->refresh($profile);

        $this->assertNotNull($history);
        $this->assertSame('rising', $profile->fresh()->ladder_level);
        $this->assertSame('seed', $history->from_level);
        $this->assertSame('rising', $history->to_level);
        $this->assertSame($profile->id, $history->creator_profile_id);
        $this->assertSame(1, CreatorLadderHistory::count());
        $this->assertStringContainsString('completed_deals:3', $history->reason);

        // A second refresh with no change writes no row.
        $this->assertNull((new CreatorLadder)->refresh($profile->fresh()));
        $this->assertSame(1, CreatorLadderHistory::count());
    }

    public function test_ladder_first_search_puts_ambassadors_before_seeds(): void
    {
        $seed = $this->profile(['display_name' => 'Seed Creator', 'trend_score' => 90]);
        $rising = $this->profile(['display_name' => 'Rising Creator', 'trend_score' => 10, 'completed_deals' => 3, 'on_time_delivery_bps' => 9000, 'rating' => 4.0, 'ladder_level' => 'rising']);
        $ambassador = $this->profile(['display_name' => 'Top Creator', 'trend_score' => 50, 'completed_deals' => 25, 'on_time_delivery_bps' => 9800, 'rating' => 4.8, 'ladder_level' => 'ambassador']);

        $ordered = CreatorProfile::query()->ladderFirst()->pluck('id')->all();

        $this->assertSame([$ambassador->id, $rising->id, $seed->id], $ordered);
        $this->assertSame('ambassador', CreatorProfile::find($ordered[0])->ladder_level);
        $this->assertSame('seed', CreatorProfile::find($ordered[2])->ladder_level);
    }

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
}
