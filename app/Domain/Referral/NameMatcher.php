<?php

namespace App\Domain\Referral;

/**
 * Deterministic fuzzy name matching. No AI service, no network:
 * normalise + similar_text + a small nickname map + first/last-name
 * cross-check. Scores are 0–100; 80 is the claim-verification threshold.
 */
final class NameMatcher
{
    /** Nickname => canonical first name. */
    private const NICKNAMES = [
        'rob' => 'robert', 'bob' => 'robert', 'bobby' => 'robert',
        'bill' => 'william', 'will' => 'william', 'liam' => 'william',
        'mike' => 'michael', 'mick' => 'michael',
        'dave' => 'david', 'davy' => 'david',
        'steve' => 'steven',
        'joe' => 'joseph', 'joey' => 'joseph',
        'tom' => 'thomas', 'tommy' => 'thomas',
        'chris' => 'christopher',
        'alex' => 'alexander',
        'sam' => 'samuel', 'sammy' => 'samuel',
        'dan' => 'daniel', 'danny' => 'daniel',
        'ben' => 'benjamin',
        'nick' => 'nicholas',
        'rick' => 'richard',
        'md' => 'mohammad', 'mohd' => 'mohammad', 'mohammed' => 'mohammad',
        'tanvir' => 'tanveer',
        'sakib' => 'sakib', 'shakib' => 'sakib',
        'rakib' => 'rakib', 'raqib' => 'rakib',
    ];

    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9\s]/u', '', $name) ?? '';
        $name = preg_replace('/\s+/', ' ', $name) ?? '';

        return trim($name);
    }

    private static function canonicalFirst(string $token): string
    {
        return self::NICKNAMES[$token] ?? $token;
    }

    /** 0–100. 100 is an exact match after normalisation. */
    public static function score(string $a, string $b): int
    {
        $na = self::normalize($a);
        $nb = self::normalize($b);

        if ($na === '' || $nb === '') {
            return 0;
        }

        if ($na === $nb) {
            return 100;
        }

        $score = 0;
        similar_text($na, $nb, $percent);
        $score = max($score, (int) round($percent));

        $ta = preg_split('/\s+/', $na) ?: [];
        $tb = preg_split('/\s+/', $nb) ?: [];

        $firstA = self::canonicalFirst($ta[0] ?? '');
        $firstB = self::canonicalFirst($tb[0] ?? '');
        $lastA = count($ta) > 1 ? end($ta) : '';
        $lastB = count($tb) > 1 ? end($tb) : '';

        // Same (canonical) first name, and the last name matches or one
        // side only gave a first name: a nickname / short-form match.
        if ($firstA !== '' && $firstA === $firstB && ($lastA === '' || $lastB === '' || $lastA === $lastB)) {
            $score = max($score, 90);
        }

        return min(100, $score);
    }

    public static function match(string $a, string $b, int $threshold = 80): bool
    {
        return self::score($a, $b) >= $threshold;
    }

    /**
     * @param  string[]  $candidates
     * @return array<int, array{name: string, score: int}> best first.
     */
    public static function rankSuggestions(string $input, array $candidates): array
    {
        $ranked = [];

        foreach ($candidates as $candidate) {
            $ranked[] = ['name' => $candidate, 'score' => self::score($input, $candidate)];
        }

        usort($ranked, fn (array $x, array $y) => $y['score'] <=> $x['score']);

        return $ranked;
    }
}
