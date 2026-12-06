<?php

namespace App\Providers;

use App\Domain\Money\CommissionCalculator;
use App\Domain\Social\NightlySnapshotService;
use App\Domain\Social\SandboxSocialApiClient;
use App\Domain\Social\SocialApiClient;
use App\Domain\Social\TrendScoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CommissionCalculator::class, fn () => CommissionCalculator::fromConfig());
        $this->app->singleton(TrendScoreService::class, fn () => TrendScoreService::fromConfig());

        // Sandbox fixture client only while TRENDSTAR_SOCIAL_SANDBOX is on.
        // In production mode the client deliberately throws: no real
        // per-platform API client exists yet, so nothing may silently
        // read fake numbers as live data.
        $this->app->bind(SocialApiClient::class, function () {
            if ((bool) config('trendstar.social.sandbox', true)) {
                return new SandboxSocialApiClient;
            }

            throw new RuntimeException('Live social API clients are not implemented yet.');
        });

        $this->app->singleton(NightlySnapshotService::class, fn ($app) => new NightlySnapshotService($app->make(SocialApiClient::class)));
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // Catch N+1 queries and silently-dropped attributes while developing.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
