<?php

namespace Tests\Feature;

use App\Domain\LaneI\ChallengeService;
use App\Models\BrandProfile;
use App\Models\ChallengePool;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ChallengeCampaignTest extends TestCase
{
    use RefreshDatabase;

    private ChallengeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ChallengeService;
    }

    public function test_create_pool_enforces_ten_to_twenty_participants(): void
    {
        $brand = $this->brand();

        try {
            $this->service->createPool($brand, $this->poolData(['participant_limit' => 9]));
            $this->fail('9 participants should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, ChallengePool::count());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->service->createPool($brand, $this->poolData(['participant_limit' => 21]));
    }

    public function test_create_pool_escrows_upfront_with_default_prize_split(): void
    {
        $pool = $this->service->createPool($this->brand(), $this->poolData());

        $this->assertSame('escrowed', $pool->status);
        $this->assertNotNull($pool->escrowed_at);
        $this->assertSame([50, 30, 20], $pool->prizeSplit());
        $this->assertSame(1_000_000, $pool->pool_amount_minor);
    }

    public function test_submit_entry_allows_one_video_per_creator_and_closes_at_deadline(): void
    {
        $pool = $this->service->createPool($this->brand(), $this->poolData());
        $creator = $this->creator('c1@example.com');

        $entry = $this->service->submitEntry($pool, $creator, 'https://example.com/video-1');
        $this->assertSame('submitted', $entry->status);
        $this->assertSame(0, $entry->counted_views);

        $this->expectException(InvalidArgumentException::class);
        $this->service->submitEntry($pool, $creator, 'https://example.com/video-2');
    }

    public function test_submit_entry_after_deadline_is_refused(): void
    {
        $pool = $this->service->createPool($this->brand(), $this->poolData());
        $creator = $this->creator('c1@example.com');

        $this->expectException(InvalidArgumentException::class);
        $this->service->submitEntry(
            $pool, $creator, 'https://example.com/video-1',
            CarbonImmutable::instance($pool->entry_deadline)->addSecond(), // 1s after the entry deadline
        );
    }

    public function test_views_inside_the_window_count_and_views_outside_are_ignored(): void
    {
        $pool = $this->service->createPool($this->brand(), $this->poolData());
        $creator = $this->creator('c1@example.com');
        $entry = $this->service->submitEntry(
            $pool, $creator, 'https://example.com/video-1',
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        // Day 10: inside the 30-day window.
        $entry = $this->service->recordViews($entry, 5000, CarbonImmutable::parse('2026-12-16 10:00:00'));
        $this->assertSame(5000, $entry->counted_views);

        // Day 31: outside the window — ignored, never counted.
        $entry = $this->service->recordViews($entry, 9000, CarbonImmutable::parse('2027-01-06 10:00:01'));
        $this->assertSame(5000, $entry->fresh()->counted_views);
        $this->assertSame(0, $entry->viewReports()->latest('id')->first()->counted_views);
    }

    public function test_judge_ranks_by_views_ties_by_earliest_and_pays_top_three_deals(): void
    {
        $brand = $this->brand();
        $pool = $this->service->createPool($brand, $this->poolData());

        // Rank 1 already completed a deal this month, so their prize earns cashback.
        $winner = $this->creator('win@example.com');
        Deal::create([
            'reference' => 'TS-11111', 'brand_user_id' => $brand->id, 'creator_user_id' => $winner->id,
            'title' => 'prior', 'amount_minor' => 100, 'approved_at' => now(),
        ]);

        $second = $this->creator('second@example.com');
        $third = $this->creator('third@example.com');
        $fourth = $this->creator('fourth@example.com');

        $e1 = $this->service->submitEntry($pool, $winner, 'https://example.com/v1', CarbonImmutable::parse('2026-12-06 10:00:00'));
        $e2 = $this->service->submitEntry($pool, $second, 'https://example.com/v2', CarbonImmutable::parse('2026-12-06 11:00:00'));
        $e3 = $this->service->submitEntry($pool, $third, 'https://example.com/v3', CarbonImmutable::parse('2026-12-06 12:00:00'));
        $e4 = $this->service->submitEntry($pool, $fourth, 'https://example.com/v4', CarbonImmutable::parse('2026-12-06 13:00:00'));

        // Tie on views between 2nd and 3rd: earliest submission wins the higher rank.
        $this->service->recordViews($e1, 9000, CarbonImmutable::parse('2026-12-07 10:00:00'));
        $this->service->recordViews($e2, 7000, CarbonImmutable::parse('2026-12-07 10:00:00'));
        $this->service->recordViews($e3, 7000, CarbonImmutable::parse('2026-12-07 10:00:00'));
        $this->service->recordViews($e4, 1000, CarbonImmutable::parse('2026-12-07 10:00:00'));

        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00'));
        $pool = $this->service->judge($pool);

        $this->assertSame('judged', $pool->status);
        $this->assertSame(1, $e1->fresh()->rank);
        $this->assertSame(2, $e2->fresh()->rank);
        $this->assertSame(3, $e3->fresh()->rank);
        $this->assertSame(4, $e4->fresh()->rank);

        // Prizes are 50/30/20 of the 1,000,000 pool; participation is 0 here
        // because the prizes already use the whole pool.
        $prizes = $pool->prizes()->with('deal')->where('kind', 'prize')->orderBy('rank')->get();
        $this->assertCount(3, $prizes);
        $this->assertSame([500_000, 300_000, 200_000], $prizes->pluck('gross_minor')->all());

        $firstPrize = $prizes[0];
        $deal = $firstPrize->deal;
        $this->assertSame('challenge_prize', $deal->source);
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(150_000, $deal->commission_minor); // 30% cut
        $this->assertSame(50_000, $deal->cashback_minor); // 2nd deal of the month: 10% back
        $this->assertSame(400_000, $deal->creator_net_minor);
        $this->assertEquals(CarbonImmutable::parse('2026-12-15 10:00:00'), $deal->payout_release_at);

        // No cashback for the 2nd-place creator: their first deal of the month.
        $this->assertSame(0, $prizes[1]->deal->cashback_minor);

        $this->expectException(InvalidArgumentException::class);
        $this->service->judge($pool);
    }

    public function test_judge_pays_participation_from_the_remainder_capped_at_the_pool(): void
    {
        $brand = $this->brand();
        // Custom split 30/20/10 leaves 40% of the pool for participation.
        $pool = $this->service->createPool($brand, $this->poolData([
            'prize_split' => [30, 20, 10],
            'participation_pay_minor' => 200_000, // 4 x 200k = 800k > 400k remainder
        ]));

        $creators = [];
        for ($i = 1; $i <= 4; $i++) {
            $creators[] = $this->creator("p{$i}@example.com");
        }
        foreach ($creators as $i => $creator) {
            $entry = $this->service->submitEntry($pool, $creator, "https://example.com/v{$i}", CarbonImmutable::parse('2026-12-06 10:00:00'));
            $this->service->recordViews($entry, (4 - $i) * 1000, CarbonImmutable::parse('2026-12-07 10:00:00'));
        }

        $pool = $this->service->judge($pool);

        // MERGE: MySQL returns SUM() as a string via PDO while SQLite returns
        // an int; cast so the strict assertions below hold on both drivers.
        $prizeTotal = (int) $pool->prizes()->where('kind', 'prize')->sum('gross_minor');
        $participationTotal = (int) $pool->prizes()->where('kind', 'participation')->sum('gross_minor');
        $this->assertSame(600_000, $prizeTotal); // 30+20+10 of 1,000,000
        // Remainder 400,000 shared by 4 participants: 100,000 each, not 200,000.
        $this->assertSame(400_000, $participationTotal);
        $this->assertSame(1_000_000, $prizeTotal + $participationTotal); // exactly the pool, never more
        $this->assertCount(4, $pool->prizes()->where('kind', 'participation')->get());
    }

    /** @return array{hashtag: string, theme: string, participant_limit: int, pool_amount_minor: int, participation_pay_minor: int, entry_deadline: string} */
    private function poolData(array $overrides = []): array
    {
        return array_merge([
            'hashtag' => '#WinterGlow',
            'theme' => 'Winter glow routine',
            'participant_limit' => 12,
            'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7)->format('Y-m-d H:i:s'),
        ], $overrides);
    }

    private function brand(): User
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $profile = new BrandProfile(['company_name' => 'Lumen Skincare']);
        $profile->user()->associate($brand)->save();

        return $brand;
    }

    private function creator(string $email): User
    {
        return User::create(['name' => 'Creator '.$email, 'email' => $email, 'password' => 'secret123A']);
    }
}
