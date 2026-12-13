<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Avatar palette contrast (audit, round 2 + WS-5C §5.10): two palette
 * seeds were too light for the white initials (.av sets color:#fff) —
 * lime #65A30D (~3.1:1) and amber #CA8A04 (~2.9:1). They were darkened
 * to #3F6212 (~7.1:1) and #A16207 (~4.9:1).
 *
 * WS-5C §5.10 darkened the six remaining sub-4.5:1 seeds the same way
 * (Tailwind -700 shades; seed 9 takes orange-800 so the two oranges
 * stay distinguishable):
 *   #E8743B (~3.0) -> #C2410C (~5.2), #3B82F6 (~3.7) -> #1D4ED8 (~6.7),
 *   #8B5CF6 (~4.2) -> #6D28D9 (~7.1), #0EA5A4 (~3.0) -> #0F766E (~5.5),
 *   #6366F1 (~4.5) -> #4338CA (~7.9), #EA580C (~3.6) -> #9A3412 (~7.3).
 * Only #DB2777 (~4.6:1) was already above the bar and is unchanged.
 *
 * Pin: every seed meets WCAG AA (>= 4.5:1 vs white) and the full
 * palette is recorded exactly, so any future recolouring is a
 * deliberate decision, not drift.
 */
class AvatarPaletteContrastTest extends TestCase
{
    /** The full palette, in seed order, with WCAG contrast vs white. */
    private const PALETTE = [
        0 => '#C2410C', // ~5.2
        1 => '#1D4ED8', // ~6.7
        2 => '#6D28D9', // ~7.1
        3 => '#0F766E', // ~5.5
        4 => '#DB2777', // ~4.6 (unchanged — already above the bar)
        5 => '#3F6212', // ~7.1
        6 => '#0F172A', // ~17.9
        7 => '#A16207', // ~4.9
        8 => '#4338CA', // ~7.9
        9 => '#9A3412', // ~7.3
    ];

    public function test_all_seeds_meet_wcag_aa_with_white_initials(): void
    {
        foreach (self::PALETTE as $seed => $hex) {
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

    public function test_palette_entries_unchanged(): void
    {
        foreach (self::PALETTE as $seed => $hex) {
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
