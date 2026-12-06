<?php

namespace Tests\Unit;

use App\Domain\Referral\NameMatcher;
use PHPUnit\Framework\TestCase;

class NameMatcherTest extends TestCase
{
    public function test_identical_names_score_100(): void
    {
        $this->assertSame(100, NameMatcher::score('Rahim Uddin', 'rahim uddin'));
        $this->assertTrue(NameMatcher::match('Rahim Uddin', 'Rahim Uddin'));
    }

    public function test_small_typo_still_matches(): void
    {
        $this->assertGreaterThanOrEqual(80, NameMatcher::score('Rahim Uddin', 'Rahim Uddn'));
        $this->assertTrue(NameMatcher::match('Rahim Uddin', 'Rahim Uddn'));
    }

    public function test_nickname_and_short_form_match(): void
    {
        $this->assertGreaterThanOrEqual(80, NameMatcher::score('Md Rahim Uddin', 'Mohammad Rahim Uddin'));
        $this->assertGreaterThanOrEqual(80, NameMatcher::score('Rahim', 'Rahim Uddin'));
        $this->assertTrue(NameMatcher::match('Md Rahim Uddin', 'Mohammad Rahim Uddin'));
    }

    public function test_different_names_do_not_match(): void
    {
        $this->assertLessThan(80, NameMatcher::score('Rahim Uddin', 'Karim Hasan'));
        $this->assertFalse(NameMatcher::match('Rahim Uddin', 'Karim Hasan'));
        $this->assertSame(0, NameMatcher::score('', 'Rahim Uddin'));
    }

    public function test_suggestions_rank_best_first(): void
    {
        $ranked = NameMatcher::rankSuggestions('Rahim Uddin', [
            'Karim Hasan',
            'Rahim Uddn',
            'Rahim Uddin',
        ]);

        $this->assertSame('Rahim Uddin', $ranked[0]['name']);
        $this->assertSame(100, $ranked[0]['score']);
        $this->assertSame('Karim Hasan', $ranked[2]['name']);
    }
}
