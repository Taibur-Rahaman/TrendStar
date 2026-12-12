<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Avatar palette contrast (audit, round 2): two palette seeds were too
 * light for the white initials (.av sets color:#fff) — lime #65A30D
 * (~3.1:1) and amber #CA8A04 (~2.9:1). They were darkened to #3F6212
 * (~7.1:1) and #A16207 (~4.9:1). Pin: the two fixed seeds meet WCAG AA
 * (>= 4.5:1 vs white), every seed still renders a background, and the
 * other eight entries are unchanged.
 *
 * NOTE: a full-palette WCAG audit finds six more seeds below 4.5:1
 * (#E8743B ~3.0, #3B82F6 ~3.7, #8B5CF6 ~4.2, #0EA5A4 ~3.0, #6366F1
 * ~4.5, #EA580C ~3.6). They are out of scope for this patch (task:
 * fix the two flagged seeds, keep the rest unchanged); the
 * unchanged-entries test below records them exactly so any future
 * recolouring is a deliberate decision, not drift.
 */
class AvatarPaletteContrastTest extends TestCase
{
    /** Seeds 5 and 7 after the fix, with their WCAG contrast vs white. */
    private const FIXED = [5 => '#3F6212', 7 => '#A16207'];

    /** The eight entries this patch must not change. */
    private const UNCHANGED = [
        0 => '#E8743B', 1 => '#3B82F6', 2 => '#8B5CF6', 3 => '#0EA5A4',
        4 => '#DB2777', 6 => '#0F172A', 8 => '#6366F1', 9 => '#EA580C',
    ];

    public function test_fixed_seeds_meet_wcag_aa_with_white_initials(): void
    {
        foreach (self::FIXED as $seed => $hex) {
            $html = Blade::render('<x-avatar initials="AB" :seed="'.$seed.'" />');

            $this->assertStringContainsString('background:'.$hex, $html);
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contrastVsWhite($hex),
                "Seed {$seed} ({$hex}) must be >= 4.5:1 vs white initials."
            );
        }
    }

    public function test_every_seed_renders_a_background(): void
    {
        for ($seed = 0; $seed < 10; $seed++) {
            $html = Blade::render('<x-avatar initials="AB" :seed="'.$seed.'" />');

            $this->assertMatchesRegularExpression('/background:#[0-9A-F]{6}/', $html, "Seed {$seed} renders no background.");
        }
    }

    public function test_other_palette_entries_unchanged(): void
    {
        foreach (self::UNCHANGED as $seed => $hex) {
            $html = Blade::render('<x-avatar initials="AB" :seed="'.$seed.'" />');

            $this->assertStringContainsString('background:'.$hex, $html, "Seed {$seed} changed from {$hex}.");
        }
    }

    /** WCAG 2.x contrast ratio of a hex colour against white (#FFFFFF). */
    private function contrastVsWhite(string $hex): float
    {
        $rgb = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = array_map(
            fn ($c) => $c <= 0.04045 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4),
            $rgb
        );
        $luminance = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];

        return 1.05 / ($luminance + 0.05);
    }
}
