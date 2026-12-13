<?php

namespace Tests\Feature;

use App\Domain\Brands\BrandAnalytics;
use App\Domain\SmartMatch\SmartMatchScorer;
use App\Domain\Social\NightlySnapshotService;
use App\Domain\Social\SocialApiClient;
use App\Enums\SocialPlatform;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Database\Seeders\CrmAdminDemoSeeder;
use Database\Seeders\DemoMarketplaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lane L18: avg_views_last_10 population + reader switch.
 *
 * (a) The nightly snapshot syncs the average of the last 10 snapshots per
 * connected social account into the owning creator profile.
 * (b) Readers (SmartMatch scorer, BrandAnalytics, creator card) use the
 * last-10 value when > 0 and fall back to avg_views when it is 0.
 * (c) The demo seeders produce non-zero last-10 values.
 */
class AvgViewsLast10Test extends TestCase
{
    use RefreshDatabase;

    /** Deterministic client: every snapshot reports avg_view 700. */
    private function service(int $avgView = 700): NightlySnapshotService
    {
        $client = new class($avgView) implements SocialApiClient
        {
            public function __construct(private readonly int $avgView) {}

            public function totalsFor(SocialAccount $account): array
            {
                return [
                    'followers' => 1000,
                    'views_prev_30d' => 10000,
                    'avg_view' => $this->avgView,
                    'engagement_rate' => 4.25,
                ];
            }

            public function fetchVideoViews(?SocialAccount $account, string $videoId): ?int
            {
                return null;
            }

            public function fetchTotalVideoViews(?SocialAccount $account, string $videoId): ?int
            {
                return null;
            }

            public function videoExists(?SocialAccount $account, string $videoId): ?bool
            {
                return null;
            }
        };

        return new NightlySnapshotService($client);
    }

    private function creatorWithAccount(array $profileOverrides = []): array
    {
        $user = User::factory()->create();
        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 50000,
            'avg_views_last_10' => 0,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ], $profileOverrides));
        $profile->user()->associate($user)->save();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'tok-123',
            'token_expires_at' => now()->addDays(60),
        ]);

        return [$user, $profile, $account];
    }

    private function snapshot(SocialAccount $account, string $date, int $avgView): void
    {
        SocialStatSnapshot::create([
            'social_account_id' => $account->id,
            'snapshot_date' => $date,
            'followers' => 100,
            'views_prev_30d' => 1000,
            'avg_view' => $avgView,
            'engagement_rate' => 2.00,
        ]);
    }

    public function test_nightly_snapshot_syncs_last_10_average_into_profile(): void
    {
        [$user, $profile, $account] = $this->creatorWithAccount();

        // 12 prior snapshots: day -12 => 100 views, day -1 => 1200.
        for ($daysAgo = 12; $daysAgo >= 1; $daysAgo--) {
            $this->snapshot($account, today()->subDays($daysAgo)->toDateString(), (13 - $daysAgo) * 100);
        }

        // Today's snapshot reports avg_view 700. Last 10 = today (700) +
        // days -1..-9 (1200..400) = 7900 / 10 = 790. Days -10..-12 drop out.
        $this->assertSame('created', $this->service(700)->snapshotFor($account, today()));

        $this->assertSame(790, (int) $profile->fresh()->avg_views_last_10);
        // The legacy column is untouched by the sync.
        $this->assertSame(50000, (int) $profile->fresh()->avg_views);
    }

    public function test_nightly_sync_averages_across_connected_accounts(): void
    {
        [$user, $profile, $accountA] = $this->creatorWithAccount();

        $accountB = SocialAccount::create([
            'user_id' => $user->id,
            'platform' => SocialPlatform::Youtube,
            'status' => 'connected',
            'access_token' => 'tok-456',
            'token_expires_at' => now()->addDays(60),
        ]);

        for ($daysAgo = 10; $daysAgo >= 1; $daysAgo--) {
            $this->snapshot($accountA, today()->subDays($daysAgo)->toDateString(), 1000);
            $this->snapshot($accountB, today()->subDays($daysAgo)->toDateString(), 500);
        }

        // Today's snapshot for A reports 1000, so A's last-10 average stays
        // 1000 and B's is 500; the profile gets the mean: 750.
        $this->service(1000)->snapshotFor($accountA, today());

        $this->assertSame(750, (int) $profile->fresh()->avg_views_last_10);
    }

    public function test_nightly_sync_skips_user_without_creator_profile(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'platform' => SocialPlatform::Instagram,
            'status' => 'connected',
            'access_token' => 'tok-123',
            'token_expires_at' => now()->addDays(60),
        ]);

        $service = $this->service();

        $this->assertSame('created', $service->snapshotFor($account, today()));
        $this->assertNull($service->syncProfileAvgViewsLast10($account));
        $this->assertSame(0, CreatorProfile::count());
    }

    public function test_scorer_uses_last_10_when_set_and_falls_back_to_avg_views(): void
    {
        $scorer = new SmartMatchScorer;

        $make = fn (array $overrides) => new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 0,
            'avg_views_last_10' => 0,
            'engagement_rate' => 0.0,
            'rating' => 0.0,
            'completed_deals' => 0,
            'trend_score' => 0,
        ], $overrides));

        // Last-10 set, legacy 0: the +10 views points still apply.
        $this->assertSame(10, $scorer->audienceScore($make(['avg_views_last_10' => 500])));
        // Last-10 0, legacy set: fallback applies.
        $this->assertSame(10, $scorer->audienceScore($make(['avg_views' => 500])));
        // Neither set: no views points.
        $this->assertSame(0, $scorer->audienceScore($make([])));
    }

    public function test_brand_analytics_uses_last_10_when_set_and_falls_back(): void
    {
        $brand = User::factory()->create();
        [$creatorUser, $profile] = $this->creatorWithAccountAsUser();

        Deal::create([
            'reference' => 'TS-L18-1',
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creatorUser->id,
            'title' => 'Deal',
            'amount_minor' => 1000000,
            'currency' => 'BDT',
            'status' => 'completed',
            'paid_out_at' => now(),
        ]);

        // Profile: last-10 80000, legacy 100000. Spend 1,000,000 minor over
        // 80,000 views => 12,500 minor per 1,000 views.
        $profile->forceFill(['avg_views_last_10' => 80000, 'avg_views' => 100000])->save();

        $analytics = BrandAnalytics::for($brand);
        $this->assertSame(80000, $analytics->avgViews());
        $this->assertSame(12500, $analytics->costPerThousandViewsMinor());

        // Last-10 cleared: falls back to the legacy 100,000 views.
        $profile->forceFill(['avg_views_last_10' => 0])->save();

        $this->assertSame(100000, $analytics->avgViews());
        $this->assertSame(10000, $analytics->costPerThousandViewsMinor());
    }

    public function test_creator_card_shows_last_10_views_not_legacy_views(): void
    {
        [$user, $profile] = $this->creatorWithAccountAsUser();
        $profile->forceFill([
            'display_name' => 'Last Ten Creator',
            'avg_views_last_10' => 80000,
            'avg_views' => 100000,
        ])->save();

        $this->get('/creators')
            ->assertOk()
            ->assertSee('Last Ten Creator')
            ->assertSee('80K')
            ->assertDontSee('100K');
    }

    public function test_seeders_produce_nonzero_last_10_values(): void
    {
        $this->seed(DemoMarketplaceSeeder::class);
        $this->seed(CrmAdminDemoSeeder::class);

        $this->assertSame(11, CreatorProfile::count());
        $this->assertSame(0, CreatorProfile::where('avg_views_last_10', '<=', 0)->count());
        $this->assertSame(0, CreatorProfile::where('avg_views_last_10', 0)->count());
    }

    /** Creator + profile without a social account (analytics/card tests). */
    private function creatorWithAccountAsUser(): array
    {
        $user = User::factory()->create();
        $profile = new CreatorProfile([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 50000,
            'avg_views_last_10' => 0,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ]);
        $profile->user()->associate($user)->save();

        return [$user, $profile];
    }
}
