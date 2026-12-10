<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Avatar "DQ" initials invisible (audit): the component rendered its
 * background in a literal style attribute AFTER $attributes->merge(...),
 * so when a caller also passed a style attribute the duplicate dropped
 * the background and white initials sat on a transparent circle.
 * Pin: every render carries exactly one style attribute and it always
 * includes the seed background, with the caller's sizing preserved.
 */
class AvatarBackgroundTest extends TestCase
{
    public function test_caller_style_and_background_combine_into_one_style_attribute(): void
    {
        $html = Blade::render('<x-avatar initials="DQ" :seed="1" size="lg" style="width:96px;height:96px;font-size:28px" />');

        $this->assertSame(1, substr_count($html, 'style="'));
        $this->assertStringContainsString('width:96px;height:96px;font-size:28px', $html);
        $this->assertStringContainsString('background:#3B82F6', $html);
        $this->assertStringContainsString('>DQ<', $html);
    }

    public function test_avatar_without_caller_style_still_has_background(): void
    {
        $html = Blade::render('<x-avatar initials="NJ" :seed="0" />');

        $this->assertSame(1, substr_count($html, 'style="'));
        $this->assertStringContainsString('background:#E8743B', $html);
    }

    public function test_background_survives_border_radius_caller_style(): void
    {
        $html = Blade::render('<x-avatar initials="DQ" :seed="1" size="lg" style="width:96px;height:96px;font-size:28px;border-radius:20px" />');

        $this->assertSame(1, substr_count($html, 'style="'));
        $this->assertStringContainsString('border-radius:20px', $html);
        $this->assertStringContainsString('background:#3B82F6', $html);
    }

    public function test_seed_wraps_around_the_palette(): void
    {
        // Seed 11 -> palette[1] again (10 colours).
        $html = Blade::render('<x-avatar initials="AB" :seed="11" />');

        $this->assertStringContainsString('background:#3B82F6', $html);
    }
}
