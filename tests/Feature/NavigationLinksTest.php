<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 6: dashboard profile links, real sidebar destinations, home step link, /creator/bio. */
class NavigationLinksTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function creatorWithProfile(string $email = 'c@example.com'): User
    {
        $user = $this->makeUser('Creator One', $email, Mode::Creator);
        $profile = new CreatorProfile(['display_name' => 'Creator One', 'category' => 'food']);
        $profile->user()->associate($user)->save();

        return $user;
    }

    public function test_creator_dashboard_links_to_the_creator_profile_flow(): void
    {
        $user = $this->makeUser('New Creator', 'new@example.com', Mode::Creator);

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee(route('creator.profile.edit'), false)
            ->assertSee('Create profile');

        $withProfile = $this->creatorWithProfile();
        $profile = $withProfile->creatorProfile()->first();
        $this->actingAs($withProfile)->get('/dashboard')->assertOk()
            ->assertSee('Edit profile')
            ->assertSee(route('creators.show', $profile), false)
            ->assertDontSee('TrendStar commission');
    }

    public function test_brand_dashboard_links_to_the_brand_profile_flow(): void
    {
        $user = $this->makeUser('Brand One', 'brand@example.com', Mode::Brand);

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee(route('brand.profile.edit'), false)
            ->assertSee('Create brand profile');
    }

    public function test_sidebar_has_no_placeholder_links_and_every_destination_is_real(): void
    {
        foreach ([Mode::Creator, Mode::Brand] as $mode) {
            $user = $this->makeUser('U '.$mode->value, $mode->value.'@example.com', $mode);

            foreach (['/dashboard', '/messages', '/wallet', '/settings', '/creator/profile', '/brand/profile', '/creator/bio'] as $url) {
                $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
                $this->assertStringNotContainsString('href="#"', $html, "Placeholder link on {$url} ({$mode->value} mode)");
            }

            $html = $this->actingAs($user)->get('/dashboard')->getContent();
            foreach (['messages.index', 'wallet.index', 'settings.index'] as $name) {
                $this->assertStringContainsString('href="'.route($name).'"', $html, "Sidebar is missing {$name}");
            }
        }

        $this->assertStringNotContainsString('href="#"', $this->get('/')->getContent());
    }

    public function test_messages_lists_the_users_deal_conversations(): void
    {
        $brand = $this->makeUser('Brand Co', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator Two', 'c2@example.com', Mode::Creator);
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        $this->actingAs($creator)->get('/messages')->assertOk()
            ->assertSee($deal->title)->assertSee('Brand Co')
            ->assertSee(route('deals.chat', $deal->conversation), false);
        $this->actingAs($stranger)->get('/messages')->assertOk()->assertDontSee($deal->title)->assertSee('No conversations yet');
    }

    public function test_wallet_shows_escrow_for_the_brand(): void
    {
        $brand = $this->makeUser('Brand Co', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator Two', 'c2@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);

        $this->actingAs($brand)->get('/wallet')->assertOk()->assertSee($deal->title)->assertSee('BDT 10,000');
        $this->actingAs($creator)->get('/wallet')->assertOk()->assertSee('No escrow yet');
    }

    public function test_settings_saves_notification_preferences_and_shows_mode_and_language(): void
    {
        $user = $this->makeUser('Settings User', 'set@example.com', Mode::Creator);

        $this->actingAs($user)->get('/settings')->assertOk()
            ->assertSee('Working mode')->assertSee('English')->assertSee('Notifications')
            ->assertSee(route('mode.update'), false);

        $this->actingAs($user)->put('/settings/notifications', ['notify' => ['dispute_updates' => '1']])->assertRedirect();
        $user->refresh();
        $this->assertFalse($user->wantsNotification('crm_issue_updates'));
        $this->assertTrue($user->wantsNotification('dispute_updates'));
    }

    public function test_home_build_your_profile_step_links_to_the_right_place(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('register', ['as' => 'creator']).'"', false);

        $creator = $this->makeUser('Home Creator', 'home@example.com', Mode::Creator);
        $html = $this->actingAs($creator)->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="build-profile-link" href="'.preg_quote(route('creator.profile.edit'), '#').'"#', $html);
    }

    public function test_creator_bio_no_longer_dead_ends(): void
    {
        $noProfile = $this->makeUser('No Profile', 'np@example.com', Mode::Creator);
        $this->actingAs($noProfile)->get('/creator/bio')->assertOk()
            ->assertSee('Create a creator profile first')
            ->assertSee('href="'.route('creator.profile.edit').'"', false);

        $withProfile = $this->creatorWithProfile('wp@example.com');
        $this->actingAs($withProfile)->get('/creator/bio')->assertOk()
            ->assertSee('Get a code')
            ->assertDontSee('Create a creator profile first');

        $this->actingAs($noProfile)->post('/creator/bio', ['platform' => 'instagram', 'handle' => 'x', 'method' => 'bio_code'])
            ->assertRedirect(route('creator.profile.edit'));
    }
}
