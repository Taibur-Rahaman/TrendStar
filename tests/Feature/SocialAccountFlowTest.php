<?php

namespace Tests\Feature;

use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SocialAccountFlowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email = 'c@example.com'): User
    {
        return User::create(['name' => 'Creator', 'email' => $email, 'password' => 'secret123A']);
    }

    private function assertNoBengaliOrEmoji(string $content): void
    {
        // Dashboard UI redesign (owner, 2026-12-09): the top-bar language
        // pill is the one sanctioned place for Bengali script — it reads
        // "EN / বাংলা" and links to Settings > Language. Strip it before
        // asserting the rest of the page is English-only.
        $content = preg_replace('/<a class="lang-pill".*?<\/a>/s', '', $content) ?? $content;
        $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', $content, 'Page contains Bengali text.');
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $content, 'Page contains emoji.');
        $this->assertStringNotContainsString('৳', $content);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/social-accounts')->assertRedirect('/login');
    }

    public function test_stats_cards_show_followers_views_average_and_engagement(): void
    {
        $user = $this->user();
        $account = SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected', 'access_token' => 'tok', 'token_expires_at' => now()->addDays(60)]);
        SocialStatSnapshot::create(['social_account_id' => $account->id, 'snapshot_date' => today(), 'followers' => 1234, 'views_prev_30d' => 5678, 'avg_view' => 250, 'engagement_rate' => 4.25, 'change_vs_prev_30d_percent' => 12.50]);

        $response = $this->actingAs($user)->get('/social-accounts');

        $response->assertOk();
        $response->assertSee('Instagram');
        $response->assertSee('1,234');
        $response->assertSee('5,678');
        $response->assertSee('250');
        $response->assertSee('4.25%');
        $response->assertSee('12.50%');
    }

    public function test_sandbox_connect_flow_creates_the_account(): void
    {
        // Security fix M4: the sandbox is opt-in now — enable it explicitly.
        config(['trendstar.social.sandbox' => true]);

        $user = $this->user();

        $connect = $this->actingAs($user)->get('/social-accounts/connect/instagram');
        $connect->assertRedirect();
        $this->assertStringContainsString('instagram_basic', $connect->headers->get('Location'));

        $state = Cache::get("social_oauth_state:{$user->id}");
        $this->assertNotEmpty($state);

        $this->actingAs($user)
            ->get('/social-accounts/callback/instagram?'.http_build_query(['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('social-accounts.index'));

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'platform' => 'instagram', 'status' => 'connected']);
    }

    public function test_bad_oauth_state_is_rejected(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/social-accounts/connect/instagram');

        $this->actingAs($user)
            ->get('/social-accounts/callback/instagram?'.http_build_query(['state' => 'wrong-state', 'code' => 'test-code']))
            ->assertRedirect(route('social-accounts.index'));

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_disconnect_keeps_snapshots(): void
    {
        $user = $this->user();
        $account = SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected', 'access_token' => 'tok', 'refresh_token' => 'ref', 'token_expires_at' => now()->addDays(60)]);
        SocialStatSnapshot::create(['social_account_id' => $account->id, 'snapshot_date' => today(), 'followers' => 10, 'views_prev_30d' => 20]);

        $this->actingAs($user)->post(route('social-accounts.disconnect', $account))->assertRedirect(route('social-accounts.index'));

        $fresh = $account->fresh();
        $this->assertSame('disconnected', $fresh->status);
        $this->assertNull($fresh->access_token);
        $this->assertDatabaseCount('social_stat_snapshots', 1);
    }

    public function test_no_cross_user_disconnect(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.com');
        $account = SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected', 'access_token' => 'tok', 'token_expires_at' => now()->addDays(60)]);

        $this->actingAs($other)->post(route('social-accounts.disconnect', $account))->assertForbidden();
        $this->assertSame('connected', $account->fresh()->status);
    }

    public function test_page_has_no_bengali_or_emoji(): void
    {
        $user = $this->user();
        $account = SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected', 'access_token' => 'tok', 'token_expires_at' => now()->addDays(3)]);
        SocialStatSnapshot::create(['social_account_id' => $account->id, 'snapshot_date' => today(), 'followers' => 10, 'views_prev_30d' => 20]);

        $response = $this->actingAs($user)->get('/social-accounts');

        $response->assertOk();
        $this->assertNoBengaliOrEmoji($response->getContent());
    }
}
