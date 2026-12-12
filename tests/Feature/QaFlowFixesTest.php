<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * QA flow fixes (live QA Groups 1–3, 2026-12-08) + missing deal UI
 * (whitelisting, promo code, hire add-ons, 50/50 milestones).
 */
class QaFlowFixesTest extends TestCase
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
        // Visit the edit page first, as a browser does: it sets the
        // session's previous URL, so a failed sub-form submit redirects
        // back to the edit page (back() falls back to "/" otherwise).
        $this->actingAs($user)->get('/creator/profile')->assertOk();

        return $user;
    }

    private function packagePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Demo Reel Package',
            'bundle_price' => 5000,
            'items' => [
                ['deliverable_type' => 'reel', 'platform' => 'instagram', 'quantity' => 1],
                ['deliverable_type' => 'story', 'platform' => 'facebook', 'quantity' => 2],
            ],
        ], $overrides);
    }

    /** (a) Rate-card selects keep the user's choice after a failed submit. */
    public function test_rate_card_selects_repopulate_from_old_input_after_failed_submit(): void
    {
        $user = $this->makeCreator();

        $response = $this->actingAs($user)->followingRedirects()->post(
            '/creator/profile/packages',
            $this->packagePayload(['title' => '']) // invalid: title is required
        );

        $response->assertOk();
        $response->assertSee('value="reel" selected', false);
        $response->assertSee('value="instagram" selected', false);
        $response->assertSee('value="story" selected', false);
        $response->assertSee('value="facebook" selected', false);
    }

    /** (a) Service + portfolio selects also keep the user's choice. */
    public function test_service_and_portfolio_selects_repopulate_from_old_input(): void
    {
        $user = $this->makeCreator();

        $response = $this->actingAs($user)->followingRedirects()->post('/creator/profile/services', [
            'title' => '', // invalid: title is required
            'description' => 'Demo service',
            'platform' => 'tiktok',
            'deliverables' => '1 Reel',
            'delivery_days' => 5,
            'revisions_included' => 1,
            'price' => 8000,
            'pricing_mode' => 'fixed',
        ]);
        $response->assertOk();
        $response->assertSee('value="tiktok" selected', false);
        $response->assertSee('value="1" selected', false);

        $response = $this->actingAs($user)->followingRedirects()->post('/creator/profile/portfolio', [
            'title' => '', // invalid: title is required
            'media_url' => 'https://www.tiktok.com/@nusrat/video/1',
            'platform' => 'youtube',
        ]);
        $response->assertOk();
        $response->assertSee('value="youtube" selected', false);
    }

    /** (b) The items hint shows after a failed submit and is gone after a good one. */
    public function test_items_hint_shows_on_failed_submit_and_clears_after_success(): void
    {
        $user = $this->makeCreator();

        $this->actingAs($user)->post('/creator/profile/packages', $this->packagePayload([
            'items' => [['deliverable_type' => '', 'platform' => '', 'quantity' => 1]],
        ]))->assertSessionHasErrors('items', null, 'package');

        $this->actingAs($user)->post('/creator/profile/packages', $this->packagePayload())->assertRedirect();
        $this->assertSame(1, $user->creatorProfile()->first()->creatorPackages()->count());

        $this->actingAs($user)->get('/creator/profile')->assertOk()
            ->assertDontSee('Add at least one deliverable with a platform.');
    }

    /** (c) Availability dates accept a typed YYYY-MM-DD string. */
    public function test_availability_accepts_typed_yyyy_mm_dd_dates(): void
    {
        $user = $this->makeCreator();

        $this->actingAs($user)->get('/creator/profile')->assertOk()
            ->assertSee('placeholder="YYYY-MM-DD"', false)
            ->assertSee('id="av-from" type="text"', false);

        $from = today()->addDays(2)->toDateString();
        $to = today()->addDays(4)->toDateString();
        $this->actingAs($user)->post('/creator/profile/availability', [
            'from' => $from, 'to' => $to, 'status' => 'available', 'note' => 'Demo QA',
        ])->assertRedirect();
        $this->assertSame(3, $user->creatorProfile()->first()->availability()->count());

        $this->actingAs($user)->post('/creator/profile/availability', [
            'from' => 'not-a-date', 'status' => 'available',
        ])->assertSessionHasErrors('from', null, 'availability');
    }

    /** (c) Campaign deadline accepts a typed YYYY-MM-DD string. */
    public function test_campaign_deadline_accepts_typed_yyyy_mm_dd_date(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/campaigns/create')->assertOk()
            ->assertSee('id="deadline" name="deadline" type="date"', false)
            ->assertDontSee('placeholder="YYYY-MM-DD"', false);

        $this->actingAs($brand)->post('/campaigns', [
            'title' => 'Demo Beauty Video Campaign',
            'brief' => 'Demo QA campaign — not real',
            'category' => 'beauty',
            'video_types_text' => 'Reel, Story',
            'budget_min' => 1000,
            'budget_max' => 5000,
            'deadline' => today()->addDays(14)->toDateString(),
            'deliverables_text' => "1 Reel on Instagram\n2 Story on Facebook",
        ])->assertRedirect();

        $this->assertDatabaseHas('campaigns', ['title' => 'Demo Beauty Video Campaign']);
    }

    /** (d) The dashboard no longer claims campaign posting opens next release. */
    public function test_dashboard_copy_no_longer_claims_posting_opens_next_release(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('Post a campaign to start hiring creators')
            ->assertSee('Post your first campaign')
            ->assertDontSee('Posting opens in the next release')
            ->assertDontSee('arrive in the next release');
    }

    /** Hire form: add-on checkboxes + milestone choice, checkbox-shaped input. */
    public function test_hire_form_offers_addons_and_milestone_choice(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, 5000);

        $this->actingAs($brand)->get("/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('add-ons are optional')
            ->assertSee('50/50')
            ->assertSee('Whitelisting');

        // The hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');

        $this->actingAs($brand)->post(
            "/campaigns/{$campaign->id}/applications/{$application->id}/hire",
            [
                'addons' => [
                    'usage_1_month' => ['code' => 'usage_1_month'],
                    'whitelisting' => ['code' => 'whitelisting', 'rate' => 50],
                ],
                'milestone_mode' => 'split_50_50',
            ]
        )->assertRedirect();

        $deal = Deal::firstOrFail();
        // Base 500,000 + 25% usage (125,000) + 50% whitelisting (250,000).
        $this->assertSame(375000, $deal->addons_amount_minor);
        $this->assertSame(875000, $deal->amount_minor);
        $this->assertSame('split_50_50', $deal->milestone_mode);
        $this->assertCount(2, $deal->milestones);
        $this->assertDatabaseHas('deal_addons', ['deal_id' => $deal->id, 'code' => 'whitelisting', 'amount_minor' => 250000]);
    }

    /** A whitelisting rate without the whitelisting tick must not hire. */
    public function test_hire_rejects_whitelisting_rate_without_the_addon_ticked(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, 5000);

        // Answer first, so the hire reaches validation instead of the gate.
        $this->answerSource($brand, 'first_deal');

        $this->actingAs($brand)->post(
            "/campaigns/{$campaign->id}/applications/{$application->id}/hire",
            ['addons' => ['whitelisting' => ['rate' => 50]], 'milestone_mode' => 'full_upfront']
        )->assertSessionHasErrors();

        $this->assertSame(0, Deal::count());
    }

    /** Deal page: whitelisting form for the brand, promo-code form for the creator. */
    public function test_deal_page_shows_whitelisting_form_to_brand_and_promo_form_to_creator(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        $this->actingAs($brand)->get("/deals/{$deal->id}")->assertOk()
            ->assertSee('Request whitelisting')
            ->assertSee('Whitelisting')
            ->assertDontSee('Get my promo code');

        $this->actingAs($creator)->get("/deals/{$deal->id}")->assertOk()
            ->assertSee('Get my promo code')
            ->assertDontSee('Request whitelisting');

        $this->actingAs($brand)->post("/deals/{$deal->id}/whitelisting", [
            'platform' => 'instagram', 'duration_days' => 30,
        ])->assertRedirect();
        $this->assertDatabaseHas('whitelisting_licenses', [
            'deal_id' => $deal->id, 'platform' => 'instagram', 'duration_days' => 30, 'status' => 'requested',
        ]);

        $this->actingAs($creator)->post("/deals/{$deal->id}/promo-code", [])->assertRedirect();
        $this->assertDatabaseHas('promo_codes', [
            'creator_user_id' => $creator->id, 'campaign_id' => $deal->campaign_id,
        ]);

        // The other side cannot use either form.
        $this->actingAs($creator)->post("/deals/{$deal->id}/whitelisting", [
            'platform' => 'instagram', 'duration_days' => 30,
        ])->assertForbidden();
        $this->actingAs($brand)->post("/deals/{$deal->id}/promo-code", [])->assertForbidden();
    }
}
