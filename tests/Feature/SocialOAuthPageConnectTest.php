<?php

namespace Tests\Feature;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\ClippingViewRefreshService;
use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\OAuthConnectService;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Deal;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WS-2 — OAuth Page-connection flow (DESIGN.md §3.2, final-product plan).
 *
 * Facebook Login → short-lived token → long-lived token
 * (fb_exchange_token) → /me/accounts → per-Page Page token stored
 * encrypted; Instagram connects the Professional account linked to a
 * Page. All Graph calls are Http::fake — no live Meta app, no live keys.
 */
class SocialOAuthPageConnectTest extends TestCase
{
    use RefreshDatabase;

    // -- fixtures ----------------------------------------------------------

    /** @var array<string, mixed> */
    private array $metaFixtures = [];

    private function user(string $email = 'creator@example.com'): User
    {
        return User::create(['name' => 'Creator', 'email' => $email, 'password' => 'secret123A']);
    }

    private function liveMetaConfig(): void
    {
        config(['trendstar.social.sandbox' => false]);
        config(['services.meta.client_id' => 'test-app-id', 'services.meta.client_secret' => 'test-app-secret']);
    }

    /**
     * Fake every Graph call the flow makes. Overrides: `code_error`
     * ([body, status] for the code exchange), `pages` (list), `instagram`
     * (linked account array or null), `video_views` (int).
     */
    private function fakeMetaGraph(array $overrides = []): void
    {
        $this->metaFixtures = array_merge([
            'code_error' => null,
            'pages' => [['id' => '111222333444555', 'name' => 'Test Page', 'access_token' => 'page-token-xyz']],
            'permissions' => [
                ['permission' => 'pages_show_list', 'status' => 'granted'],
                ['permission' => 'pages_read_engagement', 'status' => 'granted'],
                ['permission' => 'pages_manage_engagement', 'status' => 'granted'],
                ['permission' => 'read_insights', 'status' => 'granted'],
            ],
            'instagram' => ['id' => '17841400008460056', 'username' => 'test.creator'],
            'video_views' => 42137,
        ], $overrides);

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/oauth/access_token')) {
                if ($this->metaFixtures['code_error'] !== null && ($request->data()['grant_type'] ?? null) !== 'fb_exchange_token') {
                    [$body, $status] = $this->metaFixtures['code_error'];

                    return Http::response($body, $status);
                }

                if (($request->data()['grant_type'] ?? null) === 'fb_exchange_token') {
                    return Http::response(['access_token' => 'long-user-token-abc', 'token_type' => 'bearer', 'expires_in' => 5184000], 200);
                }

                return Http::response(['access_token' => 'short-user-token', 'token_type' => 'bearer', 'expires_in' => 3600], 200);
            }

            if (str_contains($url, '/me/accounts')) {
                return Http::response(['data' => $this->metaFixtures['pages']], 200);
            }

            if (str_contains($url, '/me/permissions')) {
                return Http::response(['data' => $this->metaFixtures['permissions']], 200);
            }

            if (str_contains($url, '/v27.0/111222333444555')) {
                $body = ['id' => '111222333444555'];

                if ($this->metaFixtures['instagram'] !== null) {
                    $body['instagram_business_account'] = $this->metaFixtures['instagram'];
                }

                return Http::response($body, 200);
            }

            if (str_contains($url, '/v27.0/123456789012345')) {
                return Http::response(['id' => '123456789012345', 'views' => $this->metaFixtures['video_views'], 'post_views' => 40000], 200);
            }

            return Http::response([], 404);
        });
    }

    /** Run the connect → callback round-trip for a platform over HTTP. */
    private function connectOverHttp(User $user, string $platform): \Illuminate\Testing\TestResponse
    {
        $connect = $this->actingAs($user)->get("/social-accounts/connect/{$platform}");
        $connect->assertRedirect();

        $state = Cache::get("social_oauth_state:{$user->id}");
        $this->assertNotEmpty($state);

        return $this->actingAs($user)->get("/social-accounts/callback/{$platform}?".http_build_query(['state' => $state, 'code' => 'test-code']));
    }

    // -- authorization URL ---------------------------------------------------

    public function test_facebook_authorization_url_requests_the_page_scopes(): void
    {
        $user = $this->user();
        $url = (new OAuthConnectService)->authorizationUrl(SocialPlatform::Facebook, $user);

        $this->assertStringContainsString('facebook.com', $url);
        $this->assertStringContainsString('pages_show_list', $url);
        $this->assertStringContainsString('pages_read_engagement', $url);
        $this->assertStringContainsString('pages_manage_engagement', $url);
        $this->assertStringContainsString('read_insights', $url);
        $this->assertStringContainsString('auth_type=rerequest', $url);
    }

    public function test_instagram_authorization_url_requests_the_instagram_scopes(): void
    {
        $user = $this->user();
        $url = (new OAuthConnectService)->authorizationUrl(SocialPlatform::Instagram, $user);

        $this->assertStringContainsString('instagram_basic', $url);
        $this->assertStringContainsString('instagram_manage_insights', $url);
        $this->assertStringContainsString('pages_show_list', $url);
        $this->assertStringContainsString('pages_read_engagement', $url);
    }

    // -- Facebook callback ---------------------------------------------------

    public function test_facebook_callback_stores_the_page_token_encrypted(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph();
        $user = $this->user();

        $this->connectOverHttp($user, 'facebook')->assertRedirect(route('social-accounts.index'));

        $account = SocialAccount::where('user_id', $user->id)->where('platform', SocialPlatform::Facebook)->firstOrFail();

        $this->assertSame('connected', $account->status);
        $this->assertSame('111222333444555', $account->provider_account_id);
        $this->assertSame('111222333444555', $account->page_id);
        $this->assertSame('Test Page', $account->page_name);
        // Decrypts back to the Page token / long-lived user token.
        $this->assertSame('page-token-xyz', $account->access_token);
        $this->assertSame('long-user-token-abc', $account->user_access_token);
        // ~60 days, from the fb_exchange_token expires_in (5184000s).
        $this->assertEqualsWithDelta(now()->addSeconds(5184000)->timestamp, $account->token_expires_at->timestamp, 5);
        $this->assertSame(
            ['pages_show_list', 'pages_read_engagement', 'pages_manage_engagement', 'read_insights'],
            $account->scopes_granted,
        );
        $this->assertNull($account->last_error_code);

        // At rest the tokens are ciphertext, never the plaintext.
        $raw = DB::table('social_accounts')->where('id', $account->id)->first();
        $this->assertNotEmpty($raw->access_token);
        $this->assertNotSame('page-token-xyz', $raw->access_token);
        $this->assertNotEmpty($raw->user_access_token);
        $this->assertNotSame('long-user-token-abc', $raw->user_access_token);

        // Token-exchange request shape: code → short-lived → fb_exchange_token.
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/oauth/access_token')
                && ($request->data()['grant_type'] ?? null) === 'fb_exchange_token'
                && $request->data()['client_id'] === 'test-app-id'
                && $request->data()['client_secret'] === 'test-app-secret'
                && $request->data()['fb_exchange_token'] === 'short-user-token';
        });
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/me/accounts')
                && $request->data()['access_token'] === 'long-user-token-abc';
        });
    }

    public function test_facebook_callback_with_no_pages_stores_nothing(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph(['pages' => []]);
        $user = $this->user();

        $this->connectOverHttp($user, 'facebook')
            ->assertRedirect(route('social-accounts.index'))
            ->assertSessionHasErrors('connect');

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_denied_callback_stores_nothing_and_shows_a_clean_error(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph();
        $user = $this->user();

        $this->actingAs($user)->get('/social-accounts/connect/facebook')->assertRedirect();
        $state = Cache::get("social_oauth_state:{$user->id}");

        $this->actingAs($user)
            ->get('/social-accounts/callback/facebook?'.http_build_query(['state' => $state, 'error' => 'access_denied', 'error_description' => 'The user denied your request.']))
            ->assertRedirect(route('social-accounts.index'))
            ->assertSessionHasErrors('connect');

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_invalid_code_stores_nothing_and_shows_a_clean_error(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph(['code_error' => [
            ['error' => ['message' => 'Invalid verification code format.', 'type' => 'OAuthException', 'code' => 100]],
            400,
        ]]);
        $user = $this->user();

        $this->connectOverHttp($user, 'facebook')
            ->assertRedirect(route('social-accounts.index'))
            ->assertSessionHasErrors('connect');

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_live_callback_without_credentials_shows_a_clean_error_not_a_500(): void
    {
        config(['trendstar.social.sandbox' => false]);
        config(['services.meta.client_id' => null, 'services.meta.client_secret' => null]);
        $this->fakeMetaGraph();
        $user = $this->user();

        $this->connectOverHttp($user, 'facebook')
            ->assertRedirect(route('social-accounts.index'))
            ->assertSessionHasErrors('connect');

        $this->assertDatabaseCount('social_accounts', 0);
    }

    // -- Instagram callback --------------------------------------------------

    public function test_instagram_callback_stores_the_linked_professional_account(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph();
        $user = $this->user();

        $this->connectOverHttp($user, 'instagram')->assertRedirect(route('social-accounts.index'));

        $account = SocialAccount::where('user_id', $user->id)->where('platform', SocialPlatform::Instagram)->firstOrFail();

        $this->assertSame('connected', $account->status);
        $this->assertSame('17841400008460056', $account->provider_account_id);
        $this->assertSame('111222333444555', $account->page_id);
        $this->assertSame('Test Page', $account->page_name);
        // Instagram reads use the Page token, stored encrypted.
        $this->assertSame('page-token-xyz', $account->access_token);
        $this->assertSame('long-user-token-abc', $account->user_access_token);
        $this->assertSame('test.creator', $account->metadata['instagram_username']);
    }

    public function test_instagram_callback_without_a_linked_professional_account_stores_nothing(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph(['instagram' => null]);
        $user = $this->user();

        $this->actingAs($user)->get('/social-accounts/connect/instagram')->assertRedirect();
        $state = Cache::get("social_oauth_state:{$user->id}");
        $this->assertNotEmpty($state);

        // Follow the redirect so the flashed error renders on the page,
        // the way a creator sees it after the callback.
        $this->actingAs($user)->followingRedirects()
            ->get('/social-accounts/callback/instagram?'.http_build_query(['state' => $state, 'code' => 'test-code']))
            ->assertOk()
            // The error says plainly why: personal accounts cannot be read.
            ->assertSee('Personal Instagram accounts cannot be read');

        $this->assertDatabaseCount('social_accounts', 0);
    }

    // -- sandbox ---------------------------------------------------------------

    public function test_sandbox_facebook_callback_stores_a_page_fixture(): void
    {
        config(['trendstar.social.sandbox' => true]);
        $user = $this->user();

        $this->connectOverHttp($user, 'facebook')->assertRedirect(route('social-accounts.index'));

        $account = SocialAccount::where('user_id', $user->id)->where('platform', SocialPlatform::Facebook)->firstOrFail();

        $this->assertSame('connected', $account->status);
        $this->assertSame('sandbox-page-1', $account->page_id);
        $this->assertSame('Sandbox Page', $account->page_name);
        $this->assertStringStartsWith('sandbox-token-facebook-page-', $account->access_token);
        $this->assertStringStartsWith('sandbox-token-facebook-user-', $account->user_access_token);
    }

    // -- disconnect ------------------------------------------------------------

    public function test_disconnect_wipes_tokens_but_keeps_page_name_and_snapshots(): void
    {
        $user = $this->user();
        $account = SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected',
            'provider_account_id' => '111222333444555', 'page_id' => '111222333444555', 'page_name' => 'Test Page',
            'access_token' => 'page-token-xyz', 'refresh_token' => 'ref-123', 'user_access_token' => 'long-user-token-abc',
            'token_expires_at' => now()->addDays(60), 'connected_at' => now(),
        ]);
        SocialStatSnapshot::create(['social_account_id' => $account->id, 'snapshot_date' => today(), 'followers' => 10, 'views_prev_30d' => 20]);

        $this->actingAs($user)->post(route('social-accounts.disconnect', $account))->assertRedirect(route('social-accounts.index'));

        $fresh = $account->fresh();
        $this->assertSame('disconnected', $fresh->status);
        $this->assertNull($fresh->access_token);
        $this->assertNull($fresh->refresh_token);
        $this->assertNull($fresh->user_access_token);
        $this->assertNull($fresh->token_expires_at);
        $this->assertNull($fresh->last_error_code);
        // The Page identity stays so the UI can say which Page was connected.
        $this->assertSame('Test Page', $fresh->page_name);
        $this->assertDatabaseCount('social_stat_snapshots', 1);
    }

    // -- reconnect state ---------------------------------------------------------

    public function test_error_190_marks_the_account_disconnected_and_shows_reconnect_state(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190]], 400),
        ]);

        $user = $this->user();
        $account = SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected',
            'provider_account_id' => '111222333444555', 'page_id' => '111222333444555', 'page_name' => 'Test Page',
            'access_token' => 'page-token-xyz', 'user_access_token' => 'long-user-token-abc',
            'token_expires_at' => now()->addDays(60), 'connected_at' => now(),
        ]);

        $this->assertNull((new MetaGraphSocialApiClient)->fetchVideoViews($account, '123456789012345'));

        $fresh = $account->fresh();
        $this->assertSame('disconnected', $fresh->status);
        $this->assertNull($fresh->access_token);
        $this->assertNull($fresh->user_access_token);
        $this->assertSame('190', $fresh->last_error_code);
        $this->assertNotNull($fresh->last_error_at);
        $this->assertTrue($fresh->needsReconnect());

        $html = $this->actingAs($user)->get('/social-accounts')->assertOk()->getContent();
        $this->assertStringContainsString('Reconnect your Page', $html);
        $this->assertStringContainsString('Test Page', $html);
        $this->assertStringContainsString('Reconnect Facebook', $html);
    }

    public function test_expired_status_account_shows_reconnect_state(): void
    {
        $user = $this->user();
        SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'expired',
            'provider_account_id' => '111222333444555', 'page_id' => '111222333444555', 'page_name' => 'Test Page',
            'token_expires_at' => now()->subDay(), 'connected_at' => now()->subDays(61),
        ]);

        $html = $this->actingAs($user)->get('/social-accounts')->assertOk()->getContent();
        $this->assertStringContainsString('Reconnect your Page', $html);
    }

    public function test_reconnect_after_error_190_is_a_clean_re_run_of_the_same_flow(): void
    {
        $this->liveMetaConfig();
        $user = $this->user();
        $account = SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected',
            'provider_account_id' => '111222333444555', 'page_id' => '111222333444555', 'page_name' => 'Test Page',
            'access_token' => 'page-token-xyz', 'user_access_token' => 'long-user-token-abc',
            'token_expires_at' => now()->addDays(60), 'connected_at' => now()->subDays(10),
        ]);
        $account->markTokenInvalid(190);
        $this->assertSame('disconnected', $account->fresh()->status);

        $this->fakeMetaGraph();
        $this->connectOverHttp($user, 'facebook')->assertRedirect(route('social-accounts.index'));

        $fresh = $account->fresh();
        $this->assertSame('connected', $fresh->status);
        $this->assertSame('page-token-xyz', $fresh->access_token);
        $this->assertNull($fresh->last_error_code);
        $this->assertFalse($fresh->needsReconnect());
    }

    // -- refresh wiring (item 6) -------------------------------------------------

    public function test_refresh_uses_the_oauth_stored_page_token_end_to_end(): void
    {
        $this->liveMetaConfig();
        $this->fakeMetaGraph();
        $user = $this->user();
        $user->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code']);

        // The creator connects their Page through the real callback flow.
        $this->connectOverHttp($user, 'facebook')->assertRedirect(route('social-accounts.index'));
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'platform' => 'facebook', 'status' => 'connected']);

        // …then posts a link from that Page on a clipping deal.
        [$brand, $creator, $deal] = $this->postedDealFor($user, 'https://www.facebook.com/reel/123456789012345/');
        $this->assertSame($user->id, $creator->id);

        // Merge resolution (WS-1 + WS-2): WS-1 changed the refresh service
        // to take a per-platform resolver instead of a single client; pin
        // the facebook platform to the Meta client via the resolver
        // override — the same seam WS-1's ClippingViewFetchTest uses.
        // The test's intent is unchanged: the fetch must use the
        // OAuth-stored Page token.
        $result = (new ClippingViewRefreshService(new SocialApiClientResolver(['facebook' => new MetaGraphSocialApiClient]), app(ClippingDealService::class)))->refreshDue();

        $this->assertSame(['checked' => 1, 'recorded' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseCount('clipping_view_snapshots', 1);
        $this->assertDatabaseHas('clipping_view_snapshots', ['views_total' => 42137, 'source' => 'api']);

        // The fetch used the OAuth-stored Page token, not a fixture.
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/v27.0/123456789012345')
                && $request->data()['access_token'] === 'page-token-xyz';
        });
    }

    // -- reminder command ----------------------------------------------------------

    public function test_reminder_command_lists_accounts_needing_reconnect(): void
    {
        $user = $this->user();
        $broken = SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Facebook, 'status' => 'connected',
            'access_token' => 'page-token-xyz', 'token_expires_at' => now()->addDays(60), 'connected_at' => now(),
        ]);
        $broken->markTokenInvalid(190);
        SocialAccount::create([
            'user_id' => $user->id, 'platform' => SocialPlatform::Instagram, 'status' => 'connected',
            'access_token' => 'tok', 'token_expires_at' => now()->addDays(3),
        ]);

        $this->artisan('trendstar:token-expiry-reminders')
            ->expectsOutputToContain('Facebook')
            ->expectsOutputToContain('needs reconnect')
            ->expectsOutputToContain('1 social account(s) need reconnect.')
            ->expectsOutputToContain('1 social token(s) expiring within 7 days.')
            ->assertExitCode(0);
    }

    // -- helpers -----------------------------------------------------------

    /** A funded clipping deal for the given creator, ready for submitPostLink. */
    private function fundedDealFor(User $creator): Deal
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);

        $service = app(ClippingDealService::class);
        $campaign = $service->createCampaign($brand, [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000_minor' => 1200,
            'budget_minor' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ]);
        $application = $service->apply($campaign, $creator);
        $deal = $service->hire($campaign, $application);
        $service->fund($deal);

        return $deal->fresh();
    }

    /** A posted deal (window started 2026-12-06 10:00) with the given post link. */
    private function postedDealFor(User $creator, string $postUrl): array
    {
        $deal = $this->fundedDealFor($creator);
        $brand = $deal->brand;

        app(ClippingDealService::class)->submitPostLink(
            $deal,
            $postUrl,
            CarbonImmutable::parse('2026-12-06 10:00:00'),
        );

        return [$brand, $creator, $deal->fresh()];
    }
}
