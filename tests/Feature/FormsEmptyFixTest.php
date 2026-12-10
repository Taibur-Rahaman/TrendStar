<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\UgcListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Audit "forms-empty" fixes (2026-12-10 audit, items 1–7 and 9).
 * Item 8 ("Use alias" toggle) has no code-level fix: nothing matching it
 * exists in the codebase, so it is deliberately NOT covered here — it needs
 * a live Chrome re-check first (see the audit-fixes report).
 */
class FormsEmptyFixTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function creatorPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Nusrat Jahan',
            'nickname' => 'Nush',
            'bio' => 'Skincare routines for humid weather.',
            'city' => 'Dhaka',
            'niches' => ['beauty', 'fashion'],
            'languages' => ['bangla', 'english'],
            'handles' => ['instagram' => '@nusrat.glow', 'facebook' => 'nusratglow', 'tiktok' => '', 'youtube' => ''],
            'followers_count' => 84000,
            'avg_views_last_10' => 142000,
            'engagement_rate' => '6.8',
            'audience_age_range' => '18-24',
            'audience_locations' => 'Dhaka, Chattogram',
            'available_for_work' => '1',
        ], $overrides);
    }

    private function makeCreator(): User
    {
        $user = $this->makeUser('Nusrat Jahan', 'nusrat@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload())->assertRedirect();
        $this->actingAs($user)->get('/creator/profile')->assertOk();

        return $user;
    }

    private function makeListing(User $creator, array $overrides = []): UgcListing
    {
        $creator->creatorProfile()->firstOrCreate([], [
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        return $creator->ugcListings()->create(array_merge([
            'title' => 'Test video',
            'description' => 'A ready-made food video.',
            'niche' => 'food',
            'duration_seconds' => 30,
            'video_path' => 'ugc/videos/test.mp4',
            'currency' => 'BDT',
            'nonexclusive_price_minor' => 100_000,
            'exclusive_price_minor' => 250_000,
        ], $overrides));
    }

    /** Item 1: campaign deadline is a native date input, not free text. */
    public function test_campaign_create_deadline_is_a_date_input(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/campaigns/create')->assertOk()
            ->assertSee('id="deadline" name="deadline" type="date"', false)
            ->assertDontSee('placeholder="YYYY-MM-DD"', false)
            ->assertSee('Pick a date, or type it');
    }

    /** Item 1: clipping campaign deadline is a native date input too. */
    public function test_clipping_campaign_create_deadline_is_a_date_input(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/clipping/campaigns/create')->assertOk()
            ->assertSee('id="deadline" name="deadline" type="date"', false)
            ->assertDontSee('placeholder="YYYY-MM-DD"', false);
    }

    /** Item 2: UGC niche starts on a placeholder, never pre-selected Beauty. */
    public function test_ugc_create_niche_has_placeholder_and_no_preselected_beauty(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->get('/ugc/create')->assertOk()
            ->assertSee('<option value="" disabled selected>Select niche</option>', false)
            ->assertDontSee('value="beauty" selected', false);

        // The upload buttons are branded in CSS, not bare browser defaults.
        $this->assertStringContainsString(
            '::file-selector-button',
            file_get_contents(base_path('public/css/trendstar.css')),
        );
    }

    /** Item 3: invite steps are plain divs — no <ol> marker can duplicate the roundels. */
    public function test_invite_steps_have_no_ordered_list(): void
    {
        $user = $this->makeUser('User', 'user@example.com', Mode::Creator);

        $this->actingAs($user)->get('/invite')->assertOk()
            ->assertDontSee('<ol', false)
            ->assertSee('invite-step-n', false)
            ->assertSee('Share your link');
    }

    /** Item 4: availability dates read "15 Dec", not "15Dec". */
    public function test_creator_profile_availability_dates_have_a_space(): void
    {
        $user = $this->makeCreator();
        $from = today()->addDays(2);

        $this->actingAs($user)->post('/creator/profile/availability', [
            'from' => $from->toDateString(),
            'to' => today()->addDays(4)->toDateString(),
            'status' => 'available',
            'note' => 'Demo QA',
        ])->assertRedirect();

        $this->actingAs($user)->get('/creator/profile')->assertOk()
            ->assertSee('<b>'.$from->format('j').'</b> '.$from->format('M'), false)
            ->assertDontSee('<b>'.$from->format('j').'</b>'.$from->format('M'), false);
    }

    /** Item 4 (checkbox half): niche checkboxes sit in .choices labels (gap:7px in CSS). */
    public function test_creator_profile_niche_checkboxes_are_in_choices_labels(): void
    {
        $user = $this->makeCreator();

        $this->actingAs($user)->get('/creator/profile')->assertOk()
            ->assertSee('class="choices"', false)
            ->assertSee('<label><input type="checkbox" name="niches[]"', false);
    }

    /** Item 5: owner sees an "Applications (0)" card inside the page container. */
    public function test_campaign_show_owner_sees_empty_applications_card_inside_container(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $campaign = $this->makeCampaign($brand);

        $response = $this->actingAs($brand)->get("/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('Applications (0)')
            ->assertSee('No applications yet.');

        $this->assertMatchesRegularExpression(
            '/<div class="wrap"[^>]*>.*Applications \(0\)/s',
            $response->getContent(),
        );
    }

    /** Item 6: Brand mode hides Creator Boost; Creator mode still shows it. */
    public function test_subscriptions_brand_mode_hides_creator_boost(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($brand)->get('/subscriptions')->assertOk()
            ->assertDontSee('Creator Boost')
            ->assertSee('Brand Pro')
            ->assertSee('Sponsor Premium')
            ->assertSee('align-items:start', false);

        $this->actingAs($creator)->get('/subscriptions')->assertOk()
            ->assertSee('Creator Boost');
    }

    /** Item 7: /my-creators empty state carries honest guidance + a browse link. */
    public function test_my_creators_empty_state_has_guidance(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/my-creators')->assertOk()
            ->assertSee('No creators yet.')
            ->assertSee('Trusted after 2 successful deals together')
            ->assertSee('Browse creators');
    }

    /** Item 7: /brand/disputes empty state explains the 7-day hold. */
    public function test_brand_disputes_empty_state_has_guidance(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/brand/disputes')->assertOk()
            ->assertSee('No disputes yet.')
            ->assertSee('7-day hold')
            ->assertSee('Open a dispute');
    }

    /** Item 7: analytics paywall previews the four metrics, with no numbers. */
    public function test_brand_analytics_paywall_shows_metric_preview(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/brand/analytics')->assertOk()
            ->assertSee('What Brand Pro analytics shows')
            ->assertSee('Cost per 1,000 views')
            ->assertSee('Upgrade to Brand Pro');
    }

    /** Item 7: Smart Match paywall previews what it does, with no fake matches. */
    public function test_sponsor_matches_paywall_shows_preview(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/sponsor/matches')->assertOk()
            ->assertSee('What Smart Match does')
            ->assertSee('Smart Match score')
            ->assertSee('Join Sponsor Premium');
    }

    /** Item 9: one creator shows a sparse-grid note, never the zero-item empty state. */
    public function test_creators_sparse_note_with_one_creator(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        $this->get('/creators')->assertOk()
            ->assertSee('Only 1 creator so far')
            ->assertDontSee('No creators match yet.');
    }

    /** Item 9: one campaign shows a sparse-grid note, never the zero-item empty state. */
    public function test_campaigns_sparse_note_with_one_campaign(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $this->makeCampaign($brand);

        $this->get('/campaigns')->assertOk()
            ->assertSee('Only 1 open campaign in this category so far')
            ->assertDontSee('No open campaigns in this category.');
    }

    /** Item 9: one video shows a sparse-grid note, never the zero-item empty state. */
    public function test_ugc_sparse_note_with_one_listing(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->makeListing($creator);

        $this->get('/ugc')->assertOk()
            ->assertSee('Only 1 video in the library so far')
            ->assertDontSee('No videos in the library yet.');
    }
}
