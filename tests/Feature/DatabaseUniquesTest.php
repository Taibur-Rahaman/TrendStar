<?php

namespace Tests\Feature;

use App\Domain\LaneI\ChallengeService;
use App\Enums\SocialPlatform;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\ChallengeEntry;
use App\Models\ChallengePool;
use App\Models\CreatorProfile;
use App\Models\PromoCode;
use App\Models\SmartMatchScore;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\TrendScore;
use App\Models\TrustedPair;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 2 — Scope B: the DB-level unique indexes added by migration
 * 000592. Each test inserts a valid row, then proves a duplicate on the
 * indexed pair fails at the DB level (QueryException), while the normal
 * single-insert path still passes. A final test proves the NULL behaviour
 * the indexes rely on: in both SQLite and MariaDB a unique index treats
 * NULLs as distinct, so legacy rows keyed on the *other* naming set
 * (profile ids / connected_social_account_id) with a NULL user-side id
 * are not blocked by the new indexes.
 */
class DatabaseUniquesTest extends TestCase
{
    use RefreshDatabase;

    public function test_smart_match_score_is_unique_per_sponsor_and_creator(): void
    {
        $sponsor = $this->user('sponsor@example.com');
        $creator = $this->creatorProfile('creator@example.com');

        SmartMatchScore::create([
            'sponsor_user_id' => $sponsor->id,
            'creator_profile_id' => $creator->id,
            'score' => 80,
        ]);

        $this->assertSame(1, SmartMatchScore::count());

        $this->expectException(QueryException::class);
        SmartMatchScore::create([
            'sponsor_user_id' => $sponsor->id,
            'creator_profile_id' => $creator->id,
            'score' => 90,
        ]);
    }

    public function test_challenge_entry_is_unique_per_pool_and_creator(): void
    {
        $pool = $this->pool();
        $creator = $this->user('creator@example.com');

        ChallengeEntry::create([
            'challenge_pool_id' => $pool->id,
            'creator_user_id' => $creator->id,
            'video_url' => 'https://example.com/video-1',
            'status' => 'submitted',
        ]);

        $this->assertSame(1, ChallengeEntry::count());

        $this->expectException(QueryException::class);
        ChallengeEntry::create([
            'challenge_pool_id' => $pool->id,
            'creator_user_id' => $creator->id,
            'video_url' => 'https://example.com/video-2',
            'status' => 'submitted',
        ]);
    }

    public function test_promo_code_is_unique_per_creator_and_campaign(): void
    {
        [$brand, $creator, $campaign] = $this->campaignSetup();

        PromoCode::create([
            'creator_user_id' => $creator->id,
            'campaign_id' => $campaign->id,
            'code' => 'TS-FIRST01',
            'commission_bps' => 1000,
        ]);

        $this->assertSame(1, PromoCode::count());

        $this->expectException(QueryException::class);
        PromoCode::create([
            'creator_user_id' => $creator->id,
            'campaign_id' => $campaign->id,
            'code' => 'TS-SECOND02',
            'commission_bps' => 1000,
        ]);
    }

    public function test_trusted_pair_is_unique_per_brand_and_creator(): void
    {
        $brand = $this->user('brand@example.com');
        $creator = $this->user('creator@example.com');

        TrustedPair::create([
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'successful_deals' => 1,
        ]);

        $this->assertSame(1, TrustedPair::count());

        $this->expectException(QueryException::class);
        TrustedPair::create([
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'successful_deals' => 2,
        ]);
    }

    public function test_social_stat_snapshot_is_unique_per_account_and_date(): void
    {
        $account = $this->socialAccount();

        SocialStatSnapshot::create([
            'social_account_id' => $account->id,
            'snapshot_date' => '2026-12-06',
            'followers' => 100,
        ]);

        $this->assertSame(1, SocialStatSnapshot::count());

        $this->expectException(QueryException::class);
        SocialStatSnapshot::create([
            'social_account_id' => $account->id,
            'snapshot_date' => '2026-12-06',
            'followers' => 200,
        ]);
    }

    public function test_trend_score_is_unique_per_brand_and_creator(): void
    {
        $brand = $this->user('brand@example.com');
        $creator = $this->user('creator@example.com');

        TrendScore::create([
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'score' => 75,
        ]);

        $this->assertSame(1, TrendScore::count());

        $this->expectException(QueryException::class);
        TrendScore::create([
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'score' => 80,
        ]);
    }

    public function test_nulls_do_not_collide_under_the_new_uniques(): void
    {
        // Legacy rows keyed on the other naming set carry NULL user-side ids
        // (e.g. Lane B snapshots keyed on connected_social_account_id, Lane B
        // trend scores keyed on profile ids). Two such rows with the same
        // non-NULL side must still insert: NULLs are distinct under a
        // unique index in both SQLite and MariaDB.
        $creator = $this->creatorProfile('creator@example.com');

        SocialStatSnapshot::create(['social_account_id' => null, 'snapshot_date' => '2026-12-06', 'followers' => 1]);
        SocialStatSnapshot::create(['social_account_id' => null, 'snapshot_date' => '2026-12-06', 'followers' => 2]);

        TrendScore::create(['brand_user_id' => null, 'creator_user_id' => $creator->user_id, 'score' => 10]);
        TrendScore::create(['brand_user_id' => null, 'creator_user_id' => $creator->user_id, 'score' => 20]);

        TrustedPair::create(['brand_user_id' => null, 'creator_user_id' => $creator->user_id]);
        TrustedPair::create(['brand_user_id' => null, 'creator_user_id' => $creator->user_id]);

        $this->assertSame(2, SocialStatSnapshot::count());
        $this->assertSame(2, TrendScore::count());
        $this->assertSame(2, TrustedPair::count());
    }

    private function user(string $email): User
    {
        return User::create(['name' => 'User '.$email, 'email' => $email, 'password' => 'secret123A']);
    }

    private function creatorProfile(string $email): CreatorProfile
    {
        $user = $this->user($email);

        return $user->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'beauty']);
    }

    /** @return array{User, User, Campaign} */
    private function campaignSetup(): array
    {
        $brand = $this->user('brand@example.com');
        $creator = $this->user('creator@example.com');
        $campaign = new Campaign([
            'title' => 'Launch', 'category' => 'beauty',
            'budget_min_minor' => 100_000, 'budget_max_minor' => 500_000, 'status' => 'open',
        ]);
        $campaign->owner()->associate($brand)->save();

        return [$brand, $creator, $campaign];
    }

    private function pool(): ChallengePool
    {
        $brand = $this->user('brand@example.com');
        $profile = new BrandProfile(['company_name' => 'Lumen Skincare']);
        $profile->user()->associate($brand)->save();

        return (new ChallengeService)->createPool($brand, [
            'hashtag' => '#WinterGlow',
            'theme' => 'Winter glow routine',
            'participant_limit' => 12,
            'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7)->format('Y-m-d H:i:s'),
        ]);
    }

    private function socialAccount(): SocialAccount
    {
        $user = $this->user('creator@example.com');

        return SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected',
            'access_token' => 'tok-123', 'token_expires_at' => now()->addDays(60),
        ]);
    }
}
