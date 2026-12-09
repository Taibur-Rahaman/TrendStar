<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\CreatorProfile;
use App\Models\Payout;
use App\Models\UserNavFavourite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Dashboard UI redesign (SteadFast-inspired): icon rail, balance card,
 * language pill, favourites, "Right now" rows, quick actions, wallet
 * card, and the two-column profile pages with the soft "New" rating pill.
 * All figures come from real records — nothing here invents a number.
 */
class DashboardUiRedesignTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function makeProfile($user, array $overrides = []): CreatorProfile
    {
        $profile = new CreatorProfile(array_merge([
            'display_name' => 'Test Creator',
            'category' => 'beauty',
            'bio' => 'Demo bio.',
        ], $overrides));
        $profile->user()->associate($user);
        $profile->save();

        return $profile;
    }

    /** Assert one "Right now" row shows the given value on the dashboard. */
    private function assertRightNowRow(string $html, string $label, string $value): void
    {
        $pattern = '/'.preg_quote($label, '/').'<\/span>.*?<span class="v num">'.preg_quote($value, '/').'<\/span>/s';
        $this->assertMatchesRegularExpression($pattern, $html);
    }

    public function test_creator_dashboard_shows_right_now_with_real_counts(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        // One application still waiting, on its own campaign.
        $waiting = $this->makeCampaign($brand, ['title' => 'Waiting Campaign']);
        $this->applyTo($creator, $waiting);

        // One funded deal: in progress and still waiting on the draft.
        $this->fundedDeal($brand, $creator);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        $this->assertRightNowRow($html, 'Applications waiting', '1');
        $this->assertRightNowRow($html, 'Deals in progress', '1');
        $this->assertRightNowRow($html, 'Drafts to send', '1');
        $this->assertRightNowRow($html, 'Payout in hold', 'BDT 0');
    }

    public function test_brand_dashboard_shows_right_now_with_real_counts(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $campaign = $this->makeCampaign($brand, ['title' => 'Open Campaign']);
        $this->applyTo($creator, $campaign);
        $this->fundedDeal($brand, $creator);

        $html = $this->actingAs($brand)->get('/dashboard')->assertOk()->getContent();

        // Two open campaigns (the explicit one + the funded deal's).
        $this->assertRightNowRow($html, 'Live campaigns', '2');
        $this->assertRightNowRow($html, 'Applications to review', '1');
        $this->assertRightNowRow($html, 'Deals awaiting draft', '1');
        // fundedDeal(10,000 BDT) funds the deal into escrow.
        $this->assertRightNowRow($html, 'In escrow', 'BDT 10,000');
    }

    public function test_dashboard_shows_real_wallet_totals_and_balance_card(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        Payout::create([
            'user_id' => $creator->id,
            'amount_minor' => 250000,
            'currency' => 'BDT',
            'status' => 'ready',
            'hold_release_at' => now()->addDays(7),
        ]);
        Payout::create([
            'user_id' => $creator->id,
            'amount_minor' => 100000,
            'currency' => 'BDT',
            'status' => 'held',
            'hold_release_at' => now()->addDays(7),
        ]);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        // Wallet card on the dashboard.
        $this->assertStringContainsString('BDT 2,500', $html);
        $this->assertStringContainsString('BDT 1,000', $html);
        // Top-bar balance card: headline is the ready amount, with an eye
        // toggle and a link to the wallet page.
        $this->assertStringContainsString('data-bal', $html);
        $this->assertStringContainsString('Show or hide balance', $html);
        $this->assertStringContainsString('href="'.route('wallet.index').'"', $html);
    }

    public function test_dashboard_has_quick_action_tiles_linking_to_real_routes(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertSee('Quick actions', false)
            ->assertSee('href="'.route('campaigns.index').'"', false)
            ->assertSee('href="'.route('messages.index').'"', false)
            ->assertSee('href="'.route('wallet.index').'"', false)
            ->assertSee('href="'.route('invite.index').'"', false);
    }

    public function test_brand_dashboard_links_to_clipping_campaign_create(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);

        $this->actingAs($brand)->get('/dashboard')->assertOk()
            ->assertSee('Clipping campaign', false)
            ->assertSee('href="'.route('clipping.campaigns.create').'"', false);
    }

    public function test_creator_dashboard_does_not_link_to_clipping_campaign_create(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertDontSee('href="'.route('clipping.campaigns.create').'"', false);
    }

    public function test_top_bar_language_pill_links_to_settings_and_does_not_switch_ui(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertSee('href="'.route('settings.index').'#language"', false)
            ->assertSee('>EN<', false);

        // Honesty check: Settings still says English-only; the pill opens
        // that section, it does not switch the UI language.
        $this->actingAs($creator)->get('/settings')->assertOk()
            ->assertSee('id="language"', false)
            ->assertSee('TrendStar is in English for now', false);
    }

    public function test_favourites_default_to_dashboard_messages_wallet_for_creators(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('class="fav-row"', $html);
        $favRow = substr($html, strpos($html, 'class="fav-row"'));
        $favRow = substr($favRow, 0, strpos($favRow, '</nav>'));
        $this->assertStringContainsString('Dashboard', $favRow);
        $this->assertStringContainsString('Messages', $favRow);
        $this->assertStringContainsString('Wallet', $favRow);
        $this->assertStringNotContainsString('Campaigns', $favRow);
    }

    public function test_favourite_star_toggle_persists_and_removes(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->post('/nav-favourites', ['key' => 'campaigns'])
            ->assertRedirect();
        $this->assertDatabaseHas('user_nav_favourites', [
            'user_id' => $creator->id,
            'nav_key' => 'campaigns',
        ]);

        $html = $this->actingAs($creator)->get('/dashboard')->assertOk()->getContent();
        $favRow = substr($html, strpos($html, 'class="fav-row"'));
        $favRow = substr($favRow, 0, strpos($favRow, '</nav>'));
        $this->assertStringContainsString('Campaigns', $favRow);

        // Toggling again removes it.
        $this->actingAs($creator)->post('/nav-favourites', ['key' => 'campaigns'])
            ->assertRedirect();
        $this->assertDatabaseMissing('user_nav_favourites', [
            'user_id' => $creator->id,
            'nav_key' => 'campaigns',
        ]);
    }

    public function test_favourite_toggle_rejects_unknown_keys(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->postJson('/nav-favourites', ['key' => 'not-a-nav-item'])
            ->assertStatus(422);
        $this->assertDatabaseCount('user_nav_favourites', 0);
    }

    public function test_favourite_toggle_redirects_guests_to_login(): void
    {
        $this->post('/nav-favourites', ['key' => 'dashboard'])
            ->assertRedirect('/login');
    }

    public function test_sidebar_rail_markup_has_labels_search_profile_and_stars(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);

        $this->actingAs($creator)->get('/dashboard')->assertOk()
            ->assertSee('class="nav-lbl"', false)
            ->assertSee('class="nav-search"', false)
            ->assertSee('class="side-profile"', false)
            ->assertSee('class="fav-star', false)
            ->assertSee('>Overview<', false)
            ->assertSee('>Workspace<', false)
            ->assertSee('>Profile<', false)
            ->assertSee('>Earn<', false)
            ->assertSee('action="'.route('nav-favourites.toggle').'"', false);
    }

    public function test_balance_card_is_hidden_in_the_invite_light_view(): void
    {
        $inviter = $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $code = app(\App\Domain\Referral\ReferralLedgerService::class)->issueCode($inviter)->code;
        $user = $this->makeUser('Joined Via Link', 'joined@example.com');
        $user->forceFill(['signup_invite_code' => $code])->save();

        // No profile yet, so the user is in the invite light view: the
        // invite page must not expose a wallet link (InviteAreaTest rule).
        // (The shell's balance-toggle script still mentions data-bal, so
        // assert on the card element itself, not the data attribute.)
        $html = $this->actingAs($user->fresh())->get(route('invite.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('class="bal-card"', $html);
        $this->assertStringNotContainsString('href="'.route('wallet.index').'"', $html);
    }

    public function test_profile_edit_shows_new_creator_pill_instead_of_no_reviews_yet(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->makeProfile($creator);

        $this->actingAs($creator)->get('/creator/profile')->assertOk()
            ->assertSee('New creator — no reviews yet', false)
            ->assertSee('rating-pill', false)
            ->assertDontSee('No reviews yet')
            ->assertDontSee('Star rating');
    }

    public function test_profile_edit_shows_star_and_number_when_rated(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $this->makeProfile($creator, ['avg_rating_bps' => 450]);

        $this->actingAs($creator)->get('/creator/profile')->assertOk()
            ->assertSee('4.5', false)
            ->assertSee('rating-star', false)
            ->assertDontSee('New creator — no reviews yet');
    }

    public function test_public_profile_shows_new_pill_without_star_when_unrated(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $profile = $this->makeProfile($creator);

        $this->get('/creators/'.$profile->id)->assertOk()
            ->assertSee('rating-pill', false)
            ->assertSee('>New<', false)
            ->assertDontSee('rating-star');
    }

    public function test_public_profile_shows_star_and_number_when_rated(): void
    {
        $creator = $this->makeUser('Creator', 'creator@example.com', Mode::Creator);
        $profile = $this->makeProfile($creator, ['avg_rating_bps' => 420]);

        $this->get('/creators/'.$profile->id)->assertOk()
            ->assertSee('4.2', false)
            ->assertSee('rating-star', false)
            ->assertDontSee('rating-pill');
    }
}
