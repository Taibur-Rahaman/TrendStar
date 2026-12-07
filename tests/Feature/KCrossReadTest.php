<?php

namespace Tests\Feature;

use App\Domain\Social\TrendScoreService;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\TrendScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lane L14 (Batch 2): K cross-read gap.
 *
 * Lane K writes trend_scores keyed on user ids (creator_user_id /
 * brand_user_id) with NULL B-side profile ids. B-side readers keyed on
 * profile ids must still see those rows.
 *
 * NOTE (snapshots): the same gap exists for social_stat_snapshots —
 * NightlySnapshotService writes social_account_id only, leaving
 * connected_social_account_id NULL — but it is NOT fixed here: no B-side
 * code reads ConnectedSocialAccount::socialStatSnapshots(), no B-side code
 * writes those rows at all, and no reliable mapping exists (SocialAccount
 * has no handle column; platform vocabularies differ: 'facebook' vs
 * 'facebook_page'; the two tables are different connection flows). See
 * REPORT.md for the evidence.
 */
class KCrossReadTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $brandProfile = $brand->brandProfile()->create(['company_name' => 'Brand', 'category' => 'beauty']);
        $creatorProfile = $creator->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'beauty']);

        return [$brand, $creator, $brandProfile, $creatorProfile];
    }

    public function test_k_trend_score_row_is_visible_through_the_creator_profile_relation(): void
    {
        [$brand, $creator, $brandProfile, $creatorProfile] = $this->pair();

        Deal::create([
            'reference' => 'TS-K1', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 1_000_000, 'status' => 'paid_out', 'paid_out_at' => '2026-12-06 10:00:00',
            'draft_submitted_at' => '2026-12-01 10:00:00', 'draft_review_due_at' => '2026-12-04 10:00:00',
        ]);

        $record = TrendScoreService::fromConfig()->refreshForPair($brand->id, $creator->id);

        $this->assertNotNull($record);
        $this->assertSame($creatorProfile->id, (int) $record->fresh()->creator_profile_id);
        $this->assertSame($brandProfile->id, (int) $record->fresh()->brand_profile_id);

        // B-side profile-id-keyed reader: CreatorProfile::trendScores().
        $this->assertTrue($creatorProfile->fresh()->trendScores->contains('id', $record->id));
        $this->assertTrue(TrendScore::where('brand_profile_id', $brandProfile->id)->exists());
    }

    public function test_refresh_without_a_creator_profile_still_writes_the_row(): void
    {
        // Write-time resolution must degrade to NULL (as before), never fail,
        // when the creator has no profile yet.
        $brand = User::create(['name' => 'Brand', 'email' => 'b2@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c2@example.com', 'password' => 'secret123A']);

        Deal::create([
            'reference' => 'TS-K2', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 1_000_000, 'status' => 'paid_out', 'paid_out_at' => '2026-12-06 10:00:00',
            'draft_submitted_at' => '2026-12-01 10:00:00', 'draft_review_due_at' => '2026-12-04 10:00:00',
        ]);

        $record = TrendScoreService::fromConfig()->refreshForPair($brand->id, $creator->id);

        $this->assertNotNull($record);
        $this->assertNull($record->fresh()->creator_profile_id);
        $this->assertNull($record->fresh()->brand_profile_id);
        $this->assertSame(100, $record->fresh()->score);
    }
}
