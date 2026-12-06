<?php

namespace Tests\Feature;

use App\Domain\Social\TrendScoreService;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\TrendScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrendScoreRefreshTest extends TestCase
{
    use RefreshDatabase;

    private function users(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'beauty']);

        return [$brand, $creator];
    }

    private function completedDeal(User $brand, User $creator, string $ref, bool $onTime): Deal
    {
        $submitted = $onTime ? '2026-12-01 10:00:00' : '2026-12-05 10:00:00';

        return Deal::create([
            'reference' => $ref, 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 1_000_000, 'status' => 'paid_out', 'paid_out_at' => '2026-12-06 10:00:00',
            'draft_submitted_at' => $submitted, 'draft_review_due_at' => '2026-12-04 10:00:00',
        ]);
    }

    public function test_on_time_deal_scores_one_hundred_but_stays_provisional(): void
    {
        [$brand, $creator] = $this->users();
        $this->completedDeal($brand, $creator, 'TS-1', true);

        $record = TrendScoreService::fromConfig()->refreshForPair($brand->id, $creator->id);

        $this->assertNotNull($record);
        $this->assertSame(100, $record->score);
        $this->assertTrue($record->provisional);
        $this->assertSame(1, $record->deals_count);
    }

    public function test_a_late_deal_lowers_the_score(): void
    {
        [$brand, $creator] = $this->users();
        $this->completedDeal($brand, $creator, 'TS-1', true);
        $this->completedDeal($brand, $creator, 'TS-2', false);

        $record = TrendScoreService::fromConfig()->refreshForPair($brand->id, $creator->id);

        $this->assertSame(50, $record->score);
        $this->assertTrue($record->provisional);
    }

    public function test_pair_score_is_null_with_no_shared_completed_deals(): void
    {
        [$brand, $creator] = $this->users();

        $this->assertNull(TrendScoreService::fromConfig()->pairScore($brand->id, $creator->id));
    }

    public function test_refresh_command_stores_the_score_and_syncs_the_creator_profile(): void
    {
        [$brand, $creator] = $this->users();
        $this->completedDeal($brand, $creator, 'TS-1', true);
        $this->completedDeal($brand, $creator, 'TS-2', true);
        $this->completedDeal($brand, $creator, 'TS-3', true);

        $this->artisan('trendstar:refresh-trend-scores', ['--brand' => $brand->id, '--creator' => $creator->id])
            ->expectsOutputToContain('TrendScore for pair')
            ->assertExitCode(0);

        $record = TrendScore::first();
        $this->assertNotNull($record);
        $this->assertSame(100, $record->score);
        $this->assertFalse($record->provisional);
        $this->assertSame(100, (int) CreatorProfile::where('user_id', $creator->id)->first()->trend_score);
    }
}
