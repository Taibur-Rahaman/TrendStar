<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Claude UI review fixes for the two clipping list pages: coloured status
 * pills with human labels, right-aligned money, deadline, hover/focus,
 * per-mode empty states, pagination, whole-row links, other-party display,
 * safe post links, and null-safe party names.
 */
class ClippingUiReviewTest extends TestCase
{
    use RefreshDatabase;

    // campaigns -----------------------------------------------------------

    public function test_campaign_status_pills_are_coloured_per_status(): void
    {
        $brand = $this->brand();
        $campaign = $this->postCampaign($brand);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('<span class="pill ok">Open</span>', false);

        $campaign->forceFill(['status' => 'paused'])->save();
        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('<span class="pill warn">Paused</span>', false);

        $campaign->forceFill(['status' => 'closed'])->save();
        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('<span class="pill gr">Closed</span>', false);
    }

    public function test_campaign_rate_and_budget_have_a_right_aligned_spot(): void
    {
        $brand = $this->brand();
        $this->postCampaign($brand);

        // Phone-layout fix (2026-12-13): the right-aligned spot is now the
        // .irow-side class, not an inline style — the 480px rules need to
        // override it on phones (inline styles always win), and the CSS
        // pin for .irow-side{text-align:right;flex:none} lives in
        // MobileLayoutTest.
        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('<div class="irow-side">', false)
            ->assertSee('BDT 12 per 1,000 views')
            ->assertSee('Budget BDT 10,000');
    }

    public function test_campaign_deadline_shows_ends_date_when_set(): void
    {
        $brand = $this->brand();
        $deadline = now()->addDays(9);
        $this->postCampaign($brand, ['deadline' => $deadline->toDateString()]);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('Ends '.$deadline->format('M j, Y'));
    }

    public function test_campaign_without_a_deadline_shows_no_ends_date(): void
    {
        $brand = $this->brand();
        $this->postCampaign($brand);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertDontSee('Ends ');
    }

    public function test_campaign_unknown_category_is_humanised(): void
    {
        $brand = $this->brand();
        $campaign = $this->postCampaign($brand);
        $campaign->forceFill(['category' => 'food_drink'])->save();

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('Food Drink')
            ->assertDontSee('food_drink');
    }

    public function test_campaigns_empty_state_has_a_button_and_fixed_copy(): void
    {
        $brand = $this->brand();

        $response = $this->actingAs($brand)->get('/clipping/campaigns')->assertOk();
        $response->assertSee('Post your first clipping campaign')
            ->assertDontSee('Post your first video');
        // Header button + empty-state button both link to the create form.
        $this->assertSame(2, substr_count($response->getContent(), route('clipping.campaigns.create')));
    }

    public function test_campaigns_paginate_at_twenty_per_page(): void
    {
        $brand = $this->brand();
        for ($i = 1; $i <= 21; $i++) {
            $campaign = $this->postCampaign($brand, ['title' => sprintf('Campaign %02d', $i)]);
            DB::table('campaigns')->where('id', $campaign->id)->update(['created_at' => now()->addSeconds($i)]);
        }

        $page1 = $this->actingAs($brand)->get('/clipping/campaigns')->assertOk();
        $this->assertSame(20, substr_count($page1->getContent(), 'class="irow"'));
        $page1->assertSee('page=2', false)->assertSee('Campaign 21')->assertDontSee('Campaign 01');

        $page2 = $this->actingAs($brand)->get('/clipping/campaigns?page=2')->assertOk();
        $this->assertSame(1, substr_count($page2->getContent(), 'class="irow"'));
        $page2->assertSee('Campaign 01')->assertDontSee('Campaign 21');
    }

    public function test_sidebar_groups_both_clipping_lists_under_workspace(): void
    {
        $brand = $this->brand();

        $content = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();
        $nav = $this->sidebarNav($content);

        // Nav-item labels (the balance card also mentions Wallet, so match
        // the nav label markup, not the bare word).
        $workspace = strpos($nav, '<div class="cap nav-cap">Workspace</div>');
        $wallet = strpos($nav, '<span class="nav-lbl">Wallet</span>');
        $campaigns = strpos($nav, '<span class="nav-lbl">Clipping campaigns</span>');
        $deals = strpos($nav, '<span class="nav-lbl">Clipping deals</span>');

        $this->assertNotSame(false, $workspace);
        $this->assertNotSame(false, $wallet);
        $this->assertNotSame(false, $campaigns);
        $this->assertNotSame(false, $deals);
        $this->assertLessThan($campaigns, $workspace);
        $this->assertLessThan($campaigns, $wallet);
        $this->assertLessThan($deals, $campaigns);
    }

    // deals ---------------------------------------------------------------

    public function test_deal_status_pills_are_coloured_with_human_labels(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));

        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);
        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();
        $deal = Deal::where('source', 'clipping')->firstOrFail();

        $this->assertDealPill($brand, 'warn', 'Awaiting escrow');

        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();
        $this->assertDealPill($brand, 'blue', 'Funded');

        $this->answerSource($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])->assertRedirect();
        $this->assertDealPill($brand, 'ok', 'Posted');

        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 5000, 'source' => 'api', 'read_at' => '2026-12-11 10:00:00',
        ])->assertRedirect();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);
        $this->assertDealPill($brand, 'warn', 'In hold');

        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);
        $this->assertDealPill($brand, 'gr', 'Paid out');
    }

    public function test_deal_rows_use_one_whole_row_link_and_show_the_other_party(): void
    {
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('class="stretch"', false)
            ->assertSee(route('clipping.deals.show', $deal), false)
            ->assertSee('With Creator')
            ->assertDontSee('With Brand')
            ->assertDontSee('<a class="b"', false);

        $this->actingAs($creator)->get('/clipping/deals')->assertOk()
            ->assertSee('With Brand')
            ->assertDontSee('With Creator');
    }

    public function test_brand_new_deals_show_not_started_instead_of_zero_figures(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);
        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('Not started')
            ->assertDontSee('Earned BDT 0')
            ->assertDontSee('0 views counted');
    }

    public function test_posted_deal_still_shows_its_counted_figures(): void
    {
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();

        // Posted deals have started counting, so the stored figures show —
        // 0 until the first snapshot/finalize, exactly as the show page does.
        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('0 views counted')
            ->assertSee('Earned BDT 0')
            ->assertDontSee('Not started');
    }

    public function test_published_post_link_uses_an_icon_and_safe_rel_attributes(): void
    {
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('View the published post')
            ->assertSee('https://example.com/post/1', false)
            ->assertSee('rel="nofollow ugc noopener"', false)
            ->assertSee('target="_blank"', false)
            ->assertDontSee('↗');
    }

    public function test_deals_empty_state_is_per_mode_with_the_right_button(): void
    {
        $brand = $this->brand();
        $creator = $this->creator();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('When you hire a creator')
            ->assertSee('Post one')
            ->assertDontSee('Browse clipping campaigns');

        $this->actingAs($creator)->get('/clipping/deals')->assertOk()
            ->assertSee('When a brand hires you')
            ->assertSee('Browse clipping campaigns')
            ->assertDontSee('Post one');
    }

    public function test_deals_paginate_at_twenty_per_page(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);
        for ($i = 1; $i <= 21; $i++) {
            $deal = Deal::create([
                'reference' => sprintf('TS-PAGE-%02d', $i),
                'campaign_id' => $campaign->id,
                'brand_user_id' => $brand->id,
                'creator_user_id' => $creator->id,
                'title' => 'Clip this',
                'source' => 'clipping',
                'amount_minor' => 10000,
                'currency' => 'BDT',
                'status' => 'awaiting_escrow',
            ]);
            DB::table('deals')->where('id', $deal->id)->update(['created_at' => now()->addSeconds($i)]);
        }

        $page1 = $this->actingAs($brand)->get('/clipping/deals')->assertOk();
        $this->assertSame(20, substr_count($page1->getContent(), 'class="stretch"'));
        $page1->assertSee('page=2', false)->assertSee('TS-PAGE-21')->assertDontSee('TS-PAGE-01');

        $page2 = $this->actingAs($brand)->get('/clipping/deals?page=2')->assertOk();
        $this->assertSame(1, substr_count($page2->getContent(), 'class="stretch"'));
        $page2->assertSee('TS-PAGE-01')->assertDontSee('TS-PAGE-21');
    }

    public function test_deleted_brand_or_creator_does_not_break_the_deals_list(): void
    {
        // Accounts are soft-deleted in this app (User uses SoftDeletes), and
        // a BelongsTo excludes soft-deleted parents — so deleting an account
        // leaves the deal pointing at a null relation. A hard row removal
        // cannot exist while deals reference the user (FK), so soft-delete
        // is the realistic deleted-account state.
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();
        $brand->delete();

        $this->actingAs($creator)->get('/clipping/deals')->assertOk()
            ->assertSee($deal->reference)
            ->assertSee('With Deleted account');

        [$brand2, $creator2, $deal2] = $this->postedDealWithBrandAndCreator();
        $creator2->delete();

        $this->actingAs($brand2)->get('/clipping/deals')->assertOk()
            ->assertSee($deal2->reference)
            ->assertSee('With Deleted account');
    }

    // -- helpers -----------------------------------------------------------

    private function assertDealPill(User $viewer, string $class, string $label): void
    {
        $this->actingAs($viewer)->get('/clipping/deals')->assertOk()
            ->assertSee('<span class="pill '.$class.'">'.$label.'</span>', false);
    }

    /** The sidebar <nav> only (the main content also mentions Wallet). */
    private function sidebarNav(string $content): string
    {
        $start = strpos($content, '<nav class="side" id="app-nav"');
        $this->assertNotSame(false, $start);
        $end = strpos($content, '</nav>', $start);
        $this->assertNotSame(false, $end);

        return substr($content, $start, $end - $start);
    }

    private function brand(): User
    {
        return User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
    }

    private function creator(bool $verified = true): User
    {
        $user = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);
        $user->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => $verified ? 'bio_code' : 'none',
        ]);

        return $user;
    }

    private function campaignPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 12,
            'budget' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ], $overrides);
    }

    private function postCampaign(User $brand, array $overrides = []): Campaign
    {
        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload($overrides))->assertRedirect();

        return Campaign::where('title', $overrides['title'] ?? 'Clip this')->latest('id')->firstOrFail();
    }

    /** A deal that has been hired, funded and posted. Returns [brand, creator, deal]. */
    private function postedDealWithBrandAndCreator(): array
    {
        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $deal = Deal::where('source', 'clipping')->where('campaign_id', $campaign->id)->firstOrFail();
        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();
        $this->answerSource($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])->assertRedirect();

        return [$brand, $creator, $deal->fresh()];
    }
}
