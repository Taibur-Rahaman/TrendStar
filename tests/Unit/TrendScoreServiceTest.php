<?php

namespace Tests\Unit;

use App\Domain\Social\TrendScoreInput;
use App\Domain\Social\TrendScoreService;
use PHPUnit\Framework\TestCase;

/** TrendScore: followers are never an input; missing data is excluded, never invented. */
class TrendScoreServiceTest extends TestCase
{
    private function service(): TrendScoreService
    {
        return new TrendScoreService;
    }

    public function test_weighted_mix_of_all_components(): void
    {
        $result = $this->service()->compute(new TrendScoreInput(
            viewsPerTaka: 10, onTimeRate: 1.0, revisionRate: 0.0, pairHistoryScore: 80, completedDeals: 5,
        ));

        // (40*100 + 30*100 + 20*100 + 10*80) / 100 = 98
        $this->assertSame(98, $result['score']);
        $this->assertFalse($result['provisional']);
    }

    public function test_missing_components_are_excluded_and_weights_renormalize(): void
    {
        $onlyOnTime = $this->service()->compute(new TrendScoreInput(onTimeRate: 0.5, completedDeals: 4));
        $this->assertSame(50, $onlyOnTime['score']);

        $onlyViews = $this->service()->compute(new TrendScoreInput(viewsPerTaka: 5, completedDeals: 4));
        $this->assertSame(50, $onlyViews['score']);
    }

    public function test_fake_view_flag_caps_the_score(): void
    {
        $result = $this->service()->compute(new TrendScoreInput(
            viewsPerTaka: 10, onTimeRate: 1.0, revisionRate: 0.0, pairHistoryScore: 100,
            fakeViewFlag: true, completedDeals: 5,
        ));

        $this->assertSame(40, $result['score']);
    }

    public function test_under_three_completed_deals_is_provisional(): void
    {
        $result = $this->service()->compute(new TrendScoreInput(onTimeRate: 1.0, completedDeals: 2));
        $this->assertTrue($result['provisional']);
    }

    public function test_three_completed_deals_is_not_provisional(): void
    {
        $result = $this->service()->compute(new TrendScoreInput(onTimeRate: 1.0, completedDeals: 3));
        $this->assertFalse($result['provisional']);
    }

    public function test_default_weights_sum_to_one_hundred(): void
    {
        $ref = new \ReflectionClass(TrendScoreService::class);
        $prop = $ref->getProperty('weights');
        $weights = $prop->getValue($this->service());

        $this->assertSame(100, array_sum($weights));
    }

    public function test_views_component_scales_against_the_benchmark_and_caps_at_100(): void
    {
        $atBenchmark = $this->service()->compute(new TrendScoreInput(viewsPerTaka: 10, completedDeals: 4));
        $this->assertSame(100, $atBenchmark['score']);

        $aboveBenchmark = $this->service()->compute(new TrendScoreInput(viewsPerTaka: 25, completedDeals: 4));
        $this->assertSame(100, $aboveBenchmark['score']);

        $below = $this->service()->compute(new TrendScoreInput(viewsPerTaka: 2.5, completedDeals: 4));
        $this->assertSame(25, $below['score']);
    }

    public function test_no_components_at_all_scores_zero(): void
    {
        $result = $this->service()->compute(new TrendScoreInput(completedDeals: 0));

        $this->assertSame(0, $result['score']);
        $this->assertTrue($result['provisional']);
        $this->assertSame(['views_per_taka' => null, 'on_time_rate' => null, 'revision_rate' => null, 'pair_history' => null], $result['components']);
    }
}
