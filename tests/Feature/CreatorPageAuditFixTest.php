<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\CreatorAvailability;
use App\Models\CreatorPackage;
use App\Models\CreatorProfile;
use App\Models\CustomService;
use App\Models\PortfolioItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Page audit 2026-12-10, /creators/1 (Batch 1): portfolio thumb, rate /
 * services cards, profile stats row, and the "Next 30 days" window.
 * The "DQ" avatar on this page belongs to group avatar-dq and is NOT
 * covered here.
 */
class CreatorPageAuditFixTest extends TestCase
{
    use RefreshDatabase;

    private function makeCreator(array $profileOverrides = []): CreatorProfile
    {
        $user = User::create(['name' => 'Demo Creator QA', 'email' => 'qa-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);
        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Demo Creator QA', 'category' => 'beauty',
            'niches' => ['beauty'], 'city' => 'Dhaka', 'bio' => 'Demo bio.',
            'followers_count' => 12000, 'avg_views' => 45000, 'avg_views_last_10' => 45000,
            'engagement_rate' => 5.5, 'rating' => 4.5, 'completed_deals' => 3, 'trend_score' => 70,
            'is_available' => true,
        ], $profileOverrides));
        $profile->user()->associate($user)->save();

        return $profile;
    }

    /** Demo-creator fixture: 1 thumbnail-less portfolio item, 1 package, 1 service, availability today+5..today+10 (15–20 Dec on audit day). */
    private function makeDemoCreator(): CreatorProfile
    {
        $profile = $this->makeCreator();
        PortfolioItem::create(['creator_profile_id' => $profile->id, 'title' => 'Glow routine Reel', 'media_url' => 'https://www.instagram.com/reel/abc/', 'platform' => 'instagram', 'views_at_upload' => 21000, 'sort_order' => 0]);
        PortfolioItem::create(['creator_profile_id' => $profile->id, 'title' => 'Night serum Reel', 'media_url' => 'https://www.instagram.com/reel/def/', 'platform' => 'instagram', 'thumbnail_path' => 'portfolio/thumb.webp', 'views_at_upload' => 18000, 'sort_order' => 1]);
        CreatorPackage::create(['creator_profile_id' => $profile->id, 'title' => 'Dedicated Reel', 'bundle_price_minor' => 900000, 'currency' => 'BDT', 'is_active' => true]);
        CustomService::create(['creator_profile_id' => $profile->id, 'title' => 'Story set', 'description' => 'Three stories.', 'platform' => 'instagram', 'price_minor' => 300000, 'currency' => 'BDT', 'status' => 'active', 'delivery_days' => 3, 'revisions_included' => 1, 'deliverables' => ['3 Stories']]);
        foreach (range(5, 10) as $d) {
            CreatorAvailability::create(['creator_profile_id' => $profile->id, 'date' => today()->addDays($d)->toDateString(), 'status' => 'available']);
        }

        return $profile;
    }

    private function calendarHtml(string $page): string
    {
        preg_match('#<div class="cal"[^>]*>(.*?)</div>#s', $page, $m);

        return $m[1] ?? '';
    }

    public function test_portfolio_thumbnail_is_capped_and_thumbnail_less_item_gets_a_labelled_placeholder(): void
    {
        $profile = $this->makeDemoCreator();

        $page = $this->get("/creators/{$profile->id}")->assertOk()->getContent();

        // No more giant uncapped 9:16 inline thumb; the cap lives in the stylesheet.
        $this->assertStringNotContainsString('style="aspect-ratio:9/16"', $page);
        $this->assertStringContainsString('prof-thumb', $page);
        $css = file_get_contents(public_path('css/trendstar.css'));
        $this->assertStringContainsString('.pgrid .prof-thumb{aspect-ratio:9/16;max-height:240px}', $css);
        // The thumbnail-less item is labelled with its own title inside the
        // thumb (not an empty gradient); the item WITH a thumbnail is not.
        $this->assertSame(1, substr_count($page, 'No preview image'));
        $this->assertStringContainsString('Glow routine Reel', $page);
    }

    public function test_profile_stats_render_in_a_horizontal_row(): void
    {
        $profile = $this->makeDemoCreator();

        $page = $this->get("/creators/{$profile->id}")->assertOk()->getContent();

        $this->assertStringContainsString('class="prof-stats cols-3"', $page);
        $this->assertStringNotContainsString('prof-stats" style="grid-template-columns:repeat(3,1fr)"', $page);
        $css = file_get_contents(public_path('css/trendstar.css'));
        $this->assertStringContainsString('.prof-stats.cols-3{grid-template-columns:repeat(3,1fr)}', $css);
        foreach (['Followers', 'Avg. views, last 10', 'Engagement'] as $label) {
            $this->assertStringContainsString($label, $page);
        }
    }

    public function test_rate_card_and_custom_services_cards_fit_their_content(): void
    {
        $profile = $this->makeDemoCreator();

        $page = $this->get("/creators/{$profile->id}")->assertOk()
            ->assertSee('Dedicated Reel')->assertSee('Story set')
            ->getContent();

        // Grid stretch made the shorter card fill the taller sibling's height
        // (blank white space below one line of text); align-items:start lets
        // each card fit its own content.
        $this->assertStringContainsString('align-items:start', $page);
    }

    public function test_availability_shows_the_full_30_day_window_with_spaced_dates(): void
    {
        $profile = $this->makeDemoCreator();

        $page = $this->get("/creators/{$profile->id}")->assertOk()
            ->assertSee('Next 30 days')
            ->getContent();

        $cal = $this->calendarHtml($page);
        $this->assertSame(30, substr_count($cal, '<span class="'), 'The window must render all 30 days, not just the saved rows');
        $this->assertSame(6, substr_count($cal, 'class="available"'), 'Only the 6 saved days are available');
        $this->assertSame(24, substr_count($cal, 'class="blocked"'), 'Days with no saved record render as not taking work');
        // Spaced day + month, first and last day of the window. (The day
        // number is wrapped in <b>, so assert on the rendered markup.)
        $this->assertStringContainsString('<b>'.today()->format('j').'</b> '.today()->format('M'), $cal);
        $this->assertStringContainsString('<b>'.today()->addDays(29)->format('j').'</b> '.today()->addDays(29)->format('M'), $cal);
        $this->assertStringContainsString('<b>'.today()->addDays(5)->format('j').'</b> '.today()->addDays(5)->format('M'), $cal);
        $this->assertStringNotContainsString('<b>'.today()->addDays(5)->format('j').'</b>'.today()->addDays(5)->format('M'), $page, 'No "15Dec"-style run-together date');
        // Rendering the window invents nothing: still exactly 6 saved rows.
        $this->assertSame(6, $profile->availability()->count());
    }

    public function test_availability_window_shows_all_blocked_when_nothing_is_marked(): void
    {
        $profile = $this->makeCreator();

        $page = $this->get("/creators/{$profile->id}")->assertOk()
            ->assertSee('Next 30 days')
            ->getContent();

        $cal = $this->calendarHtml($page);
        $this->assertSame(30, substr_count($cal, '<span class="'));
        $this->assertSame(30, substr_count($cal, 'class="blocked"'));
    }
}
