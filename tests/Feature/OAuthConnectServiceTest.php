<?php

namespace Tests\Feature;

use App\Domain\Social\OAuthConnectService;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class OAuthConnectServiceTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
    }

    public function test_only_read_only_scopes_are_requested(): void
    {
        foreach (SocialPlatform::cases() as $platform) {
            foreach ($platform->scopes() as $scope) {
                // TrendStar never posts: no publish / write scope, ever.
                // The two `manage_*` scopes below are the exception to
                // the old blanket "no manage" rule — Meta requires
                // `pages_manage_engagement` + `instagram_manage_insights`
                // to read a Page's videos/insights and a linked
                // Instagram Professional account (DESIGN.md §3). They
                // are used read-only; no code path posts or writes.
                $this->assertStringNotContainsStringIgnoringCase('publish', $scope);
                $this->assertStringNotContainsStringIgnoringCase('write', $scope);
            }
        }

        $this->assertSame(['pages_show_list', 'pages_read_engagement', 'pages_manage_engagement', 'read_insights'], SocialPlatform::Facebook->scopes());
        $this->assertSame(['instagram_basic', 'instagram_manage_insights', 'pages_show_list', 'pages_read_engagement'], SocialPlatform::Instagram->scopes());
        $this->assertSame(['youtube.readonly', 'yt-analytics.readonly'], SocialPlatform::Youtube->scopes());
        $this->assertSame(['user.info.basic', 'video.list'], SocialPlatform::Tiktok->scopes());
    }

    public function test_sandbox_token_last_sixty_days(): void
    {
        // Security fix M4: the sandbox is opt-in now — enable it explicitly.
        config(['trendstar.social.sandbox' => true]);

        $user = $this->user();
        $service = new OAuthConnectService;

        $url = $service->authorizationUrl(SocialPlatform::Instagram, $user);
        $this->assertStringContainsString('instagram_basic', $url);

        $state = Cache::get("social_oauth_state:{$user->id}");
        $this->assertNotEmpty($state);

        $account = $service->handleCallback(SocialPlatform::Instagram, $state, 'test-code', $user);

        $this->assertSame('connected', $account->status);
        $this->assertStringStartsWith('sandbox-token-', $account->access_token);
        $this->assertEquals(now()->addDays(60)->startOfDay(), $account->token_expires_at->copy()->startOfDay());

        // Live exchange throws until provider credentials are set.
        config(['trendstar.social.sandbox' => false]);
        $service->authorizationUrl(SocialPlatform::Youtube, $user);
        $liveState = Cache::get("social_oauth_state:{$user->id}");

        try {
            $service->handleCallback(SocialPlatform::Youtube, $liveState, 'test-code', $user);
            $this->fail('Live exchange should throw without credentials.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not configured', $e->getMessage());
        }
    }

    public function test_seven_day_reconnect_reminder_window(): void
    {
        $user = $this->user();
        $service = new OAuthConnectService;

        SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected', 'token_expires_at' => now()->addDays(3)]);
        SocialAccount::create(['user_id' => $user->id, 'platform' => SocialPlatform::Youtube, 'status' => 'connected', 'token_expires_at' => now()->addDays(30)]);

        $expiring = $service->expiringSoon();

        $this->assertCount(1, $expiring);
        $this->assertSame('instagram', $expiring->first()->platform->value);
    }

    public function test_disconnect_wipes_tokens_but_keeps_snapshots(): void
    {
        $user = $this->user();
        $service = new OAuthConnectService;

        $account = SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected',
            'access_token' => 'tok-123', 'refresh_token' => 'ref-123', 'token_expires_at' => now()->addDays(60),
        ]);
        SocialStatSnapshot::create(['social_account_id' => $account->id, 'snapshot_date' => today(), 'followers' => 100, 'views_prev_30d' => 500]);

        $service->disconnect($account, $user);

        $fresh = $account->fresh();
        $this->assertSame('disconnected', $fresh->status);
        $this->assertNull($fresh->access_token);
        $this->assertNull($fresh->refresh_token);
        $this->assertDatabaseCount('social_stat_snapshots', 1);
    }
}
