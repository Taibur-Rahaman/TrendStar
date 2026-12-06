<?php

namespace Tests\Unit;

use App\Domain\SmartMatch\SmartMatchScorer;
use App\Models\CreatorProfile;
use Tests\TestCase;

class SmartMatchScorerTest extends TestCase
{
    private SmartMatchScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scorer = new SmartMatchScorer;
    }

    private function creator(array $overrides = []): CreatorProfile
    {
        return new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'food',
            'niche_label' => 'Home cooking',
            'avg_views' => 100000,
            'engagement_rate' => 5.0,
            'rating' => 4.5,
            'completed_deals' => 5,
            'trend_score' => 70,
        ], $overrides));
    }

    public function test_same_niche_high_view_creator_beats_off_niche_creator(): void
    {
        $sameNiche = $this->creator(['avg_views' => 200000]);
        $offNiche = $this->creator([
            'category' => 'tech',
            'niche_label' => 'Tech reviews',
            'avg_views' => 500000,
            'engagement_rate' => 10.0,
            'rating' => 5.0,
            'completed_deals' => 20,
            'trend_score' => 100,
        ]);

        $this->assertGreaterThan(
            $this->scorer->score($offNiche, 'food', ['home', 'diy', 'productivity']),
            $this->scorer->score($sameNiche, 'food', ['home', 'diy', 'productivity']),
        );
    }

    public function test_adjacent_niche_scores_between_primary_and_off_niche(): void
    {
        $base = ['avg_views' => 100000, 'engagement_rate' => 5.0, 'rating' => 4.5, 'completed_deals' => 5, 'trend_score' => 70];
        $primary = $this->scorer->score($this->creator($base), 'food', ['home', 'diy', 'productivity']);
        $adjacent = $this->scorer->score($this->creator(array_merge($base, ['category' => 'home', 'niche_label' => 'Home & Living'])), 'food', ['home', 'diy', 'productivity']);
        $offNiche = $this->scorer->score($this->creator(array_merge($base, ['category' => 'tech', 'niche_label' => 'Tech reviews'])), 'food', ['home', 'diy', 'productivity']);

        $this->assertGreaterThan($adjacent, $primary);
        $this->assertGreaterThan($offNiche, $adjacent);
        $this->assertSame(40, $this->scorer->nicheScore($this->creator($base), 'food', ['home']));
        $this->assertSame(25, $this->scorer->nicheScore($this->creator(['category' => 'home', 'niche_label' => 'Home & Living']), 'food', ['home']));
        $this->assertSame(0, $this->scorer->nicheScore($this->creator(['category' => 'tech', 'niche_label' => 'Tech reviews']), 'food', ['home']));
    }

    public function test_niche_label_matching_counts_for_adjacent_keys(): void
    {
        $diy = $this->creator(['category' => 'home', 'niche_label' => 'DIY']);

        $this->assertTrue(SmartMatchScorer::matchesNiche($diy, 'diy'));
        $this->assertTrue(SmartMatchScorer::matchesNiche($diy, 'home'));
        $this->assertFalse(SmartMatchScorer::matchesNiche($diy, 'food'));
        $this->assertSame(25, $this->scorer->nicheScore($diy, 'food', ['home', 'diy', 'productivity']));
    }

    public function test_audience_score_scales_engagement_and_rewards_view_data(): void
    {
        $this->assertSame(20, $this->scorer->audienceScore($this->creator(['engagement_rate' => 5.0, 'avg_views' => 100000])));
        $this->assertSame(30, $this->scorer->audienceScore($this->creator(['engagement_rate' => 10.0, 'avg_views' => 100000])));
        $this->assertSame(30, $this->scorer->audienceScore($this->creator(['engagement_rate' => 25.0, 'avg_views' => 100000])));
        $this->assertSame(0, $this->scorer->audienceScore($this->creator(['engagement_rate' => 0.0, 'avg_views' => 0])));
        $this->assertSame(10, $this->scorer->audienceScore($this->creator(['engagement_rate' => 0.0, 'avg_views' => 500])));
    }

    public function test_performance_score_uses_trend_rating_and_deals(): void
    {
        $this->assertSame(30, $this->scorer->performanceScore($this->creator(['trend_score' => 100, 'rating' => 5.0, 'completed_deals' => 20])));
        $this->assertSame(0, $this->scorer->performanceScore($this->creator(['trend_score' => 0, 'rating' => 0.0, 'completed_deals' => 0])));
        $this->assertSame(18, $this->scorer->performanceScore($this->creator(['trend_score' => 50, 'rating' => 4.0, 'completed_deals' => 4])));
    }

    public function test_total_score_is_capped_at_100(): void
    {
        $perfect = $this->creator([
            'engagement_rate' => 10.0,
            'avg_views' => 1000000,
            'rating' => 5.0,
            'completed_deals' => 20,
            'trend_score' => 100,
        ]);

        $this->assertSame(100, $this->scorer->score($perfect, 'food', ['home']));
        $this->assertLessThanOrEqual(100, $this->scorer->score($perfect, 'food', ['home']));
    }

    public function test_scoring_is_deterministic(): void
    {
        $creator = $this->creator();

        $this->assertSame(
            $this->scorer->score($creator, 'food', ['home', 'diy', 'productivity']),
            $this->scorer->score($creator, 'food', ['home', 'diy', 'productivity']),
        );
    }
}
