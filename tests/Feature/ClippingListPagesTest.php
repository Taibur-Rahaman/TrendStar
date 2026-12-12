<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Clipping list pages (fix for the live 405 on GET /clipping/campaigns and
 * the missing clipping deals list): the signed-in brand's clipping
 * campaigns and the signed-in user's clipping deals, with empty states,
 * ownership scoping, and sidebar links.
 */
class ClippingListPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_both_lists(): void
    {
        $this->get('/clipping/campaigns')->assertRedirect('/login');
        $this->get('/clipping/deals')->assertRedirect('/login');
    }

    public function test_brand_sees_own_clipping_campaign_in_the_list(): void
    {
        $brand = $this->brand();
        $campaign = $this->postCampaign($brand);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('Clipping campaigns')
            ->assertSee('Clip this')
            ->assertSee('Open')
            ->assertSee('BDT 12 per 1,000 views')
            ->assertSee('BDT 10,000')
            ->assertSee('0 applicants')
            ->assertSee('Post a clipping campaign')
            ->assertSee(route('clipping.campaigns.create'), false)
            ->assertSee(route('clipping.campaigns.show', $campaign), false)
            ->assertDontSee('No clipping campaigns yet');
    }

    public function test_campaigns_list_shows_an_empty_state_when_the_brand_has_none(): void
    {
        $brand = $this->brand();

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertSee('No clipping campaigns yet');
    }

    public function test_brand_does_not_see_another_brands_clipping_campaigns(): void
    {
        [$brand, $other] = [$this->brand(), $this->brand()];
        $this->postCampaign($other);

        $this->actingAs($brand)->get('/clipping/campaigns')->assertOk()
            ->assertDontSee('Clip this')
            ->assertSee('No clipping campaigns yet');
    }

    public function test_creator_mode_is_forbidden_from_the_campaigns_list(): void
    {
        $creator = $this->creator();

        // Same rule as posting a campaign: Brand mode only.
        $this->actingAs($creator)->get('/clipping/campaigns')->assertForbidden();
    }

    public function test_create_form_is_still_reachable_after_adding_the_index(): void
    {
        $brand = $this->brand();

        // Regression guard for the route order: /clipping/campaigns/create
        // must not be swallowed by the {campaign} show route or the index.
        $this->actingAs($brand)->get('/clipping/campaigns/create')->assertOk()
            ->assertSee('Post a clipping campaign');
    }

    public function test_brand_and_creator_see_their_clipping_deal_in_the_list(): void
    {
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('Clipping deals')
            ->assertSee('Clip this')
            ->assertSee($deal->reference)
            ->assertSee('Posted')
            ->assertSee('0 views counted')
            ->assertSee('Earned BDT 0')
            ->assertSee('View the published post')
            ->assertSee('https://example.com/post/1', false)
            ->assertSee(route('clipping.deals.show', $deal), false)
            ->assertDontSee('No clipping deals yet');

        $this->actingAs($creator)->get('/clipping/deals')->assertOk()
            ->assertSee($deal->reference)
            ->assertSee('Clip this');
    }

    public function test_non_party_does_not_see_the_clipping_deal(): void
    {
        [$brand, $creator, $deal] = $this->postedDealWithBrandAndCreator();
        $stranger = $this->brand();

        $this->actingAs($stranger)->get('/clipping/deals')->assertOk()
            ->assertDontSee($deal->reference)
            ->assertDontSee('Clip this')
            ->assertSee('No clipping deals yet');
    }

    public function test_deals_list_shows_an_empty_state_when_there_are_no_deals(): void
    {
        $brand = $this->brand();

        $this->actingAs($brand)->get('/clipping/deals')->assertOk()
            ->assertSee('No clipping deals yet');
    }

    public function test_sidebar_links_to_the_new_lists(): void
    {
        $brand = $this->brand();
        $creator = $this->creator();

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee(route('clipping.campaigns.index'), false)
            ->assertSee(route('clipping.deals.index'), false);

        // Creators get the deals list but never the brand-only campaigns list.
        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertSee(route('clipping.deals.index'), false)
            ->assertDontSee(route('clipping.campaigns.index'), false);
    }

    // -- helpers (mirroring ClippingFlowTest) -----------------------------

    private function brand(): User
    {
        return User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
    }

    private function creator(bool $verified = true): User
    {
        // active_mode is set explicitly: a freshly created in-memory model
        // does not carry the DB column default ('creator'), and the
        // CampaignPolicy::create check reads it via isInMode().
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

    private function postCampaign(User $brand): Campaign
    {
        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload())->assertRedirect();

        return Campaign::where('title', 'Clip this')->firstOrFail();
    }

    /** A deal that has been hired, funded and posted. Returns [brand, creator, deal]. */
    private function postedDealWithBrandAndCreator(): array
    {
        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        // The clipping hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $deal = Deal::where('source', 'clipping')->firstOrFail();
        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();
        // The post-link route sits behind the first-deal gate too.
        $this->answerSource($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])->assertRedirect();

        return [$brand, $creator, $deal->fresh()];
    }
}
