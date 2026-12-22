<?php

namespace Tests\Feature;

use App\Domain\LaneI\LiveSessionService;
use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Read-route (GET) authorization sweep: the two clear gaps where a read
 * page was wider than every sibling — the live-session show page (its
 * write siblings are party-gated) and the clipping campaign page (the
 * regular campaign page 404s non-open campaigns for non-owners).
 */
class ReadRouteAuthzSweepTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email): User
    {
        return User::create(['name' => 'User '.$email, 'email' => $email, 'password' => 'secret123A']);
    }

    public function test_live_session_show_is_party_only(): void
    {
        $brand = $this->user('brand@example.com');
        $profile = new BrandProfile(['company_name' => 'Northwind Tea']);
        $profile->user()->associate($brand)->save();

        $creator = $this->user('creator@example.com');
        $creatorProfile = new CreatorProfile(['display_name' => 'Creator', 'category' => 'food']);
        $creatorProfile->user()->associate($creator)->save();

        $session = (new LiveSessionService)->schedule($brand, $creator, [
            'title' => 'Winter blend launch live',
            'scheduled_at' => '2026-12-20 18:00:00',
            'products' => [['name' => 'Tea Set', 'price_minor' => 250_000]],
            'flat_fee_minor' => 500_000,
            'affiliate_rate_percent' => 15,
            'promo_code' => 'WINTER10',
            'takeover_instructions' => 'Take over the brand page for one hour.',
        ]);

        // Guest is sent to login; a signed-in third party gets 403 and
        // never sees the private page contents.
        $this->get("/live-sessions/{$session->id}")->assertRedirect(route('login'));

        $stranger = $this->user('stranger@example.com');
        $this->actingAs($stranger)->get("/live-sessions/{$session->id}")
            ->assertForbidden()
            ->assertDontSee('Take over the brand page for one hour.');

        // Both parties still see the page.
        $this->actingAs($brand)->get("/live-sessions/{$session->id}")
            ->assertOk()
            ->assertSee('Winter blend launch live');
        $this->actingAs($creator)->get("/live-sessions/{$session->id}")
            ->assertOk()
            ->assertSee('Winter blend launch live');
    }

    public function test_clipping_campaign_show_hides_non_open_campaigns_from_non_owners(): void
    {
        $brand = User::create([
            'name' => 'Brand', 'email' => 'brand@example.com',
            'password' => 'secret123A', 'active_mode' => Mode::Brand,
        ]);

        $this->actingAs($brand)->post('/clipping/campaigns', [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 12,
            'budget' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ])->assertRedirect();

        $campaign = Campaign::where('title', 'Clip this')->firstOrFail();
        $stranger = $this->user('stranger@example.com');

        // Open clipping campaigns stay public, as designed.
        $this->app->make('auth')->forgetGuards();
        $this->get("/clipping/campaigns/{$campaign->id}")->assertOk()->assertSee('Clip this');
        $this->actingAs($stranger)->get("/clipping/campaigns/{$campaign->id}")->assertOk();

        // Paused or closed: owner-only, mirroring the regular campaign page.
        foreach (['paused', 'closed'] as $status) {
            $campaign->forceFill(['status' => $status])->save();

            $this->app->make('auth')->forgetGuards();
            $this->get("/clipping/campaigns/{$campaign->id}")->assertNotFound();
            $this->actingAs($stranger)->get("/clipping/campaigns/{$campaign->id}")->assertNotFound();
            $this->actingAs($brand)->get("/clipping/campaigns/{$campaign->id}")
                ->assertOk()
                ->assertSee('Clip this');
        }
    }
}
