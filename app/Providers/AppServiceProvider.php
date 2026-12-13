<?php

namespace App\Providers;

use App\Domain\Money\CommissionCalculator;
use App\Domain\Social\NightlySnapshotService;
use App\Domain\TriplePay\AffiliateTracker;
use App\Domain\TriplePay\TriplePayCalculator;
use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\SandboxSocialApiClient;
use App\Domain\Social\SocialApiClient;
use App\Domain\Social\TrendScoreService;
use App\Models\Admin;
use App\Services\Admin\CommissionSettings;
use App\Services\Admin\PlatformSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CommissionCalculator::class, fn () => CommissionCalculator::fromConfig());
        $this->app->singleton(TrendScoreService::class, fn () => TrendScoreService::fromConfig());
        // TriplePayCalculator takes primitive ints, so the container cannot
        // build it (or AffiliateTracker) on its own — without these the
        // promo-code route 500s on every call.
        $this->app->singleton(TriplePayCalculator::class, fn () => TriplePayCalculator::fromConfig());
        $this->app->singleton(AffiliateTracker::class, fn ($app) => new AffiliateTracker($app->make(TriplePayCalculator::class)));

        // Sandbox fixture client only while TRENDSTAR_SOCIAL_SANDBOX is on.
        // Sandbox off: the real Meta Graph client, but ONLY once a Meta
        // app exists (META_APP_ID + META_APP_SECRET set). Without it the
        // client deliberately throws: no real per-platform API client
        // exists yet, so nothing may silently read fake numbers as live
        // data. (The creator-Page OAuth flow that mints the Page token
        // this client reads lives in OAuthConnectService + MetaOAuthService;
        // it needs the same Meta app — see DESIGN.md §3.2 / §8.5.)
        //
        // Per-video fetching does NOT use this binding: the refresh
        // service resolves one client per platform via
        // SocialApiClientResolver (WS-1: Meta / YouTube / TikTok, each
        // gated on its own config), so an unconfigured platform skips
        // instead of throwing. This binding stays for the nightly
        // account totals (NightlySnapshotService::totalsFor).
        $this->app->bind(SocialApiClient::class, function () {
            if ((bool) config('trendstar.social.sandbox', false)) {
                return new SandboxSocialApiClient;
            }

            if (config('services.meta.client_id') && config('services.meta.client_secret')) {
                return new MetaGraphSocialApiClient;
            }

            throw new RuntimeException('Live social API clients are not implemented yet.');
        });

        $this->app->singleton(NightlySnapshotService::class, fn ($app) => new NightlySnapshotService($app->make(SocialApiClient::class)));
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // Admin-edited money rates (admin_settings) override the config
        // file defaults. No-op when the table/DB is missing (migrations,
        // fresh install), so boot never fails on settings.
        CommissionSettings::applyOverrides();

        // Brief 8b: admin-edited platform settings (non-money), same idea.
        PlatformSettings::applyOverrides();

        // Admin-account management (create/disable admin) is super-admin
        // only (Batch 2, admin QA #76). The management UI/routes are
        // Brief 8a's job; this gate is the enforcement point they use.
        Gate::define('manage-admins', fn (Admin $admin) => $admin->isSuperAdmin());

        // Catch N+1 queries and silently-dropped attributes while developing.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
