<?php

namespace Tests\Feature;

use App\Domain\SmartMatch\SmartMatchScorer;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Jobs\ComputeSmartMatches;
use App\Models\CreatorProfile;
use App\Models\SmartMatchScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartMatchJobTest extends TestCase
{
    use RefreshDatabase;

    private function creator(array $overrides = []): CreatorProfile
    {
        $user = User::factory()->create();
        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 100000,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ], $overrides));
        $profile->user()->associate($user)->save();

        return $profile;
    }

    private function sponsor(): User
    {
        $user = User::factory()->create();
        app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::SponsorPremium, ['niche' => 'food']);

        return $user;
    }

    public function test_job_stores_scores_for_members(): void
    {
        $sponsor = $this->sponsor();
        $top = $this->creator(['display_name' => 'Top Food Creator', 'trend_score' => 91]);
        $paid = $this->creator(['display_name' => 'Paid Food Creator', 'trend_score' => 70]);
        app(SubscriptionService::class)->subscribe($paid->user, SubscriptionPlan::CreatorBoost);

        ComputeSmartMatches::dispatch();

        $this->assertDatabaseHas('smart_match_scores', [
            'sponsor_user_id' => $sponsor->id,
            'creator_profile_id' => $top->id,
            'score' => app(SmartMatchScorer::class)->score($top, 'food', ['home', 'diy', 'productivity']),
            'group' => 'primary',
            'badge' => 'Top',
        ]);
        $this->assertDatabaseHas('smart_match_scores', [
            'sponsor_user_id' => $sponsor->id,
            'creator_profile_id' => $paid->id,
            'badge' => 'Premium',
        ]);
    }

    public function test_job_skips_off_niche_creators_and_non_member_sponsors(): void
    {
        $sponsor = $this->sponsor();
        $nonMember = User::factory()->create();
        $offNiche = $this->creator(['display_name' => 'Off Niche Star', 'category' => 'tech', 'niche_label' => 'Tech reviews', 'trend_score' => 99]);
        $this->creator(['display_name' => 'Top Food Creator', 'trend_score' => 91]);

        ComputeSmartMatches::dispatch();

        $this->assertDatabaseMissing('smart_match_scores', ['creator_profile_id' => $offNiche->id]);
        $this->assertDatabaseMissing('smart_match_scores', ['sponsor_user_id' => $nonMember->id]);
        $this->assertSame(1, SmartMatchScore::where('sponsor_user_id', $sponsor->id)->count());
    }

    public function test_job_is_idempotent_on_rerun(): void
    {
        $sponsor = $this->sponsor();
        $this->creator(['display_name' => 'Top Food Creator', 'trend_score' => 91]);

        ComputeSmartMatches::dispatch();
        $first = SmartMatchScore::where('sponsor_user_id', $sponsor->id)->get(['creator_profile_id', 'score', 'group', 'badge'])->toArray();

        ComputeSmartMatches::dispatch();
        $second = SmartMatchScore::where('sponsor_user_id', $sponsor->id)->get(['creator_profile_id', 'score', 'group', 'badge'])->toArray();

        $this->assertCount(1, $first);
        $this->assertSame($first, $second);
    }

    public function test_artisan_command_computes_scores(): void
    {
        $sponsor = $this->sponsor();
        $this->creator(['display_name' => 'Top Food Creator', 'trend_score' => 91]);

        $this->artisan('trendstar:smart-match')
            ->expectsOutputToContain('Smart Match scores updated: 1')
            ->assertExitCode(0);

        $this->artisan('trendstar:smart-match', ['--sponsor' => (string) $sponsor->id])
            ->expectsOutputToContain('Smart Match scores updated: 1')
            ->assertExitCode(0);

        $this->artisan('trendstar:smart-match', ['--sponsor' => '999999'])
            ->assertExitCode(1);
    }
}
