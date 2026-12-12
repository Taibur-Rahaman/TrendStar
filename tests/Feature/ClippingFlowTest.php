<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClippingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_rate_below_the_floor_is_rejected(): void
    {
        $brand = $this->brand();

        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload(['rate_per_1000' => 5]))
            ->assertSessionHasErrors('rate_per_1000');

        $this->assertDatabaseMissing('campaigns', ['title' => 'Clip this']);
    }

    public function test_rate_at_the_floor_is_accepted(): void
    {
        $brand = $this->brand();

        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload(['rate_per_1000' => 12]))
            ->assertRedirect();

        $this->assertDatabaseHas('campaigns', [
            'title' => 'Clip this',
            'is_clipping' => true,
            'clipping_rate_per_1000_minor' => 1200,
        ]);
    }

    public function test_admin_floor_overrides_the_config_default(): void
    {
        $brand = $this->brand();
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->actingAs($admin, 'admin')
            ->post('/admin/clipping-rate-floors', ['category' => 'food', 'rate_per_1000' => 20])
            ->assertRedirect('/admin');

        $this->assertDatabaseHas('clipping_rate_floors', ['category' => 'food', 'rate_per_1000_minor' => 2000]);

        // BDT 15 is now below the Admin floor of BDT 20.
        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload(['rate_per_1000' => 15]))
            ->assertSessionHasErrors('rate_per_1000');

        // At the Admin floor it passes.
        $this->actingAs($brand)->post('/clipping/campaigns', $this->campaignPayload(['rate_per_1000' => 20]))
            ->assertRedirect();
    }

    public function test_unverified_creator_cannot_apply(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator(verified: false)];
        $campaign = $this->postCampaign($brand);

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")
            ->assertRedirect()
            ->assertSessionHasErrors('apply');

        $this->assertDatabaseMissing('campaign_applications', ['campaign_id' => $campaign->id]);
    }

    public function test_unverified_creator_cannot_apply_via_the_regular_route(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator(verified: false)];
        $campaign = $this->postCampaign($brand);

        // The regular apply form would let any creator join with a free-form
        // rate and no verification check at all.
        $this->actingAs($creator)->post("/campaigns/{$campaign->id}/apply", [
            'quoted_rate' => 5000,
            'message' => 'Trying the regular route.',
        ])->assertRedirect("/clipping/campaigns/{$campaign->id}")
            ->assertSessionHasErrors('apply');

        $this->assertDatabaseMissing('campaign_applications', ['campaign_id' => $campaign->id]);
    }

    public function test_verified_creator_is_redirected_to_the_clipping_page_via_the_regular_route(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);

        // Even a verified creator must use the clipping flow (the rate is
        // fixed per 1,000 views, not a free-form quote).
        $this->actingAs($creator)->post("/campaigns/{$campaign->id}/apply", [
            'quoted_rate' => 5000,
        ])->assertRedirect("/clipping/campaigns/{$campaign->id}")
            ->assertSessionHasErrors('apply');

        $this->assertDatabaseMissing('campaign_applications', ['campaign_id' => $campaign->id]);
    }

    public function test_regular_campaign_page_hides_the_apply_form_for_clipping_campaigns(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator(verified: false)];
        $campaign = $this->postCampaign($brand);

        $this->actingAs($creator)->get("/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('This is a clipping campaign', false)
            ->assertSee('clipping/campaigns/'.$campaign->id, false)
            ->assertDontSee('Send application', false);
    }

    public function test_clipping_page_shows_verify_prompt_to_unverified_creators_and_form_to_verified(): void
    {
        [$brand, $creator] = [$this->brand(), $this->creator(verified: false)];
        $campaign = $this->postCampaign($brand);

        $this->actingAs($creator)->get("/clipping/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('Only creators with a verified handle can apply', false)
            ->assertSee('href="'.route('creator.bio.index').'"', false)
            ->assertDontSee('Apply as a verified creator', false);

        $verified = $this->creator();
        $this->actingAs($verified)->get("/clipping/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('Apply as a verified creator', false)
            ->assertDontSee('Verify your handle first', false);
    }

    public function test_full_flow_finalize_and_release(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));

        [$brand, $creator] = [$this->brand(), $this->creator()];
        $campaign = $this->postCampaign($brand);

        // Verified creator applies; brand hires, funds; creator posts.
        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();
        // The clipping hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")->assertRedirect();

        $deal = Deal::where('source', 'clipping')->firstOrFail();
        $this->assertSame('awaiting_escrow', $deal->status);

        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();
        $this->assertSame('funded', $deal->fresh()->status);

        // The post-link route sits behind the first-deal gate too.
        $this->answerSource($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])->assertRedirect();
        $this->assertSame('posted', $deal->fresh()->status);

        // 5,000 views inside the window.
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 5000, 'source' => 'api', 'read_at' => '2026-12-11 10:00:00',
        ])->assertRedirect();

        // Window ends 2027-01-05 10:00; finalize the day after.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        // 5,000 views x BDT 12 / 1,000 = BDT 60 = 6,000 minor; 30% cut = 1,800; 1st deal, no cashback.
        $this->assertSame(6000, (int) $deal->amount_minor);
        $this->assertSame(1800, (int) $deal->platform_cut_minor);
        $this->assertSame(0, (int) $deal->cashback_minor);
        $this->assertSame(4200, (int) $deal->creator_net_minor);
        $this->assertEquals(CarbonImmutable::parse('2027-01-13 10:00:00'), $deal->payout_release_at);
        $this->assertSame(5000, (int) $deal->clippingDeal->views_counted);

        // After the 7-day hold the payout releases.
        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);

        $this->assertSame('paid_out', $deal->fresh()->status);
        $this->assertNotNull($deal->fresh()->paid_out_at);
    }

    public function test_finalize_before_the_window_ends_is_refused(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $deal = $this->postedDeal();

        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $this->assertSame('posted', $deal->fresh()->status);
    }

    public function test_fake_flag_blocks_finalize(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $deal = $this->postedDeal();
        $this->flagDeal($deal, true);

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $this->assertSame('posted', $deal->fresh()->status);
    }

    public function test_fake_flag_blocks_release(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $deal = $this->finalizedDeal();
        $this->flagDeal($deal, true);

        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);

        $this->assertSame('in_hold', $deal->fresh()->status);
    }

    public function test_video_deleted_mid_window_counts_only_views_before_deletion(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$brand, $deal] = $this->postedDealWithBrand();

        // 5,000 views on day 5, video deleted on day 10, 9,000 views on day 15.
        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 5000, 'source' => 'api', 'read_at' => '2026-12-11 10:00:00',
        ]);
        $this->flagDeal($deal, false, '2026-12-16 10:00:00');
        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 9000, 'source' => 'api', 'read_at' => '2026-12-21 10:00:00',
        ]);

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(5000, (int) $deal->clippingDeal->views_counted);
        $this->assertSame(6000, (int) $deal->amount_minor);
    }

    public function test_video_deleted_during_hold_blocks_release(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        $deal = $this->finalizedDeal();

        // Deleted on 2027-01-10, during the hold (finalized 2027-01-06, release due 2027-01-13).
        $this->flagDeal($deal, false, '2027-01-10 10:00:00');

        $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);

        $this->assertSame('in_hold', $deal->fresh()->status);
    }

    // -- helpers ----------------------------------------------------------

    private function brand(): User
    {
        // Security fix M5: clipping campaigns need Brand mode — the helper
        // user must actually be in Brand mode for the flow to work.
        return User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
    }

    private function creator(bool $verified = true): User
    {
        $user = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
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

    /** A deal that has been hired, funded and posted (window started 2026-12-06 10:00). */
    private function postedDeal(): Deal
    {
        [$brand, $deal] = $this->postedDealWithBrand();

        return $deal;
    }

    private function postedDealWithBrand(): array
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

        return [$brand, $deal->fresh()];
    }

    /** A posted deal finalized at 2027-01-06 (5,000 views, BDT 60 earned, release due 2027-01-13). */
    private function finalizedDeal(): Deal
    {
        [$brand, $deal] = $this->postedDealWithBrand();

        $this->actingAs($brand)->post("/clipping/deals/{$deal->clippingDeal->id}/snapshots", [
            'views_total' => 5000, 'source' => 'api', 'read_at' => '2026-12-11 10:00:00',
        ])->assertRedirect();

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00'));
        $this->artisan('clipping:finalize-due')->assertExitCode(0);

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);

        return $deal;
    }

    private function flagDeal(Deal $deal, bool $flagged, ?string $deletedAt = null): void
    {
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops-'.uniqid().'@trendstar.test', 'password' => 'a-long-admin-secret']);

        $payload = ['fake_view_flagged' => $flagged ? '1' : '0'];
        if ($deletedAt !== null) {
            $payload['video_deleted_at'] = $deletedAt;
        }

        $this->actingAs($admin, 'admin')
            ->post("/admin/clipping-deals/{$deal->clippingDeal->id}/flag", $payload)
            ->assertRedirect();
    }
}
