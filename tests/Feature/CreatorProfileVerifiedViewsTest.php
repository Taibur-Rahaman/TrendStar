<?php

namespace Tests\Feature;

use App\Enums\SocialPlatform;
use App\Models\CreatorProfile;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WS-5C §5.12 / G12: the "Avg. views, last 10" headline on the public
 * creator profile is labelled by source.
 *
 * - With a connected social account whose latest snapshot has a
 *   positive average, the headline shows the platform-verified
 *   average, labelled "Verified · {platform}".
 * - Without one, it shows the self-reported profile figure, labelled
 *   "Self-reported".
 * - Selection rule: the latest snapshot by snapshot_date across the
 *   creator's connected accounts (not the highest figure, not the
 *   first account).
 * - Only currently-connected accounts count; a disconnected account's
 *   snapshots and a zero-average snapshot fall back to self-reported.
 * - Column note: the nightly sync writes the connected-account average
 *   to `avg_view`; `avg_views` is the bio-verification side's column
 *   and is read as a fallback.
 */
class CreatorProfileVerifiedViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_with_snapshot_shows_verified_figure_and_label(): void
    {
        [$user, $profile, $account] = $this->creatorWithAccount();
        $this->snapshot($account, today()->toDateString(), avgView: 250);

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('250')
            ->assertSee('Verified · Instagram')
            ->assertDontSee('80K')
            ->assertDontSee('100K')
            ->assertDontSee('Self-reported');
    }

    public function test_profile_without_snapshot_shows_self_reported_figure_and_label(): void
    {
        [$user, $profile] = $this->creatorWithoutAccount();

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('80K')
            ->assertSee('Self-reported')
            ->assertDontSee('Verified');
    }

    public function test_latest_snapshot_across_accounts_wins_not_the_highest_figure(): void
    {
        [$user, $profile, $instagram] = $this->creatorWithAccount();
        $youtube = SocialAccount::create([
            'user_id' => $user->id,
            'platform' => SocialPlatform::Youtube,
            'status' => 'connected',
            'access_token' => 'tok-456',
            'token_expires_at' => now()->addDays(60),
        ]);

        // Older Instagram snapshot with the bigger figure…
        $this->snapshot($instagram, today()->subDays(4)->toDateString(), avgView: 1000);
        // …loses to the newer YouTube snapshot with the smaller figure.
        $this->snapshot($youtube, today()->toDateString(), avgView: 250);

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('250')
            ->assertSee('Verified · YouTube')
            ->assertDontSee('1K')
            ->assertDontSee('Verified · Instagram');
    }

    public function test_disconnected_account_snapshot_falls_back_to_self_reported(): void
    {
        [$user, $profile, $account] = $this->creatorWithAccount();
        $account->forceFill(['status' => 'disconnected'])->save();
        $this->snapshot($account, today()->toDateString(), avgView: 250);

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('80K')
            ->assertSee('Self-reported')
            ->assertDontSee('Verified');
    }

    public function test_zero_average_snapshot_falls_back_to_self_reported(): void
    {
        [$user, $profile, $account] = $this->creatorWithAccount();
        $this->snapshot($account, today()->toDateString(), avgView: 0);

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('80K')
            ->assertSee('Self-reported')
            ->assertDontSee('Verified');
    }

    public function test_legacy_avg_views_column_is_read_as_a_fallback(): void
    {
        [$user, $profile, $account] = $this->creatorWithAccount();
        $this->snapshot($account, today()->toDateString(), avgView: 0, avgViews: 400);

        $this->get("/creators/{$profile->id}")
            ->assertOk()
            ->assertSee('400')
            ->assertSee('Verified · Instagram')
            ->assertDontSee('80K');
    }

    /** Creator + profile + one connected Instagram account. */
    private function creatorWithAccount(): array
    {
        [$user, $profile] = $this->creatorWithoutAccount();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'tok-123',
            'token_expires_at' => now()->addDays(60),
        ]);

        return [$user, $profile, $account];
    }

    /** Creator + profile, no social account. Last-10 80,000, legacy 100,000. */
    private function creatorWithoutAccount(): array
    {
        $user = User::factory()->create();
        $profile = new CreatorProfile([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 100000,
            'avg_views_last_10' => 80000,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ]);
        $profile->user()->associate($user)->save();

        return [$user, $profile];
    }

    private function snapshot(SocialAccount $account, string $date, int $avgView = 0, int $avgViews = 0): void
    {
        SocialStatSnapshot::create([
            'social_account_id' => $account->id,
            'snapshot_date' => $date,
            'followers' => 100,
            'views_prev_30d' => 1000,
            'avg_view' => $avgView,
            'avg_views' => $avgViews,
            'engagement_rate' => 2.00,
        ]);
    }
}
