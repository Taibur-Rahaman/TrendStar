<?php

namespace Tests\Feature;

use App\Domain\Social\SandboxSocialApiClient;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapshotSocialStatsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Security fix M4: the sandbox is off by default — these tests
        // exercise the sandbox fixture client, so they opt in explicitly.
        config(['trendstar.social.sandbox' => true]);
    }

    private function account(array $overrides = []): SocialAccount
    {
        $user = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);

        return SocialAccount::create(array_merge([
            'user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected',
            'access_token' => 'tok-123', 'token_expires_at' => now()->addDays(60),
        ], $overrides));
    }

    public function test_one_snapshot_per_account_per_day(): void
    {
        $account = $this->account();

        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);

        $this->assertDatabaseCount('social_stat_snapshots', 1);
        $snapshot = SocialStatSnapshot::first();
        $totals = (new SandboxSocialApiClient)->totalsFor($account->fresh());
        $this->assertSame($totals['followers'], (int) $snapshot->followers);
        $this->assertSame($totals['views_prev_30d'], (int) $snapshot->views_prev_30d);
        $this->assertSame(today()->toDateString(), $snapshot->snapshot_date->toDateString());
    }

    public function test_same_day_snapshot_is_skipped(): void
    {
        $this->account();

        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);
        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);

        $this->assertDatabaseCount('social_stat_snapshots', 1);
    }

    public function test_change_is_measured_against_the_snapshot_from_thirty_days_ago(): void
    {
        $account = $this->account();
        SocialStatSnapshot::create([
            'social_account_id' => $account->id, 'snapshot_date' => today()->subDays(30),
            'followers' => 100, 'views_prev_30d' => 1000, 'avg_view' => 100, 'engagement_rate' => 2.00,
        ]);

        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);

        $totals = (new SandboxSocialApiClient)->totalsFor($account->fresh());
        $expected = round((($totals['views_prev_30d'] - 1000) / 1000) * 100, 2);
        $today = SocialStatSnapshot::whereDate('snapshot_date', today())->first();

        $this->assertEquals($expected, (float) $today->change_vs_prev_30d_percent);
    }

    public function test_expired_token_is_marked_expired_and_not_snapshotted(): void
    {
        $account = $this->account(['token_expires_at' => now()->subDay()]);

        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);

        $this->assertSame('expired', $account->fresh()->status);
        $this->assertDatabaseCount('social_stat_snapshots', 0);
    }

    public function test_disconnected_account_is_never_snapshotted(): void
    {
        $this->account(['status' => 'disconnected', 'access_token' => null, 'token_expires_at' => null]);

        $this->artisan('trendstar:snapshot-social-stats')->assertExitCode(0);

        $this->assertDatabaseCount('social_stat_snapshots', 0);
    }

    public function test_token_expiry_reminders_list_tokens_expiring_within_seven_days(): void
    {
        $this->account(['token_expires_at' => now()->addDays(3)]);

        $this->artisan('trendstar:token-expiry-reminders')
            ->expectsOutputToContain('Instagram')
            ->expectsOutputToContain('1 social token(s) expiring within 7 days.')
            ->assertExitCode(0);
    }
}
