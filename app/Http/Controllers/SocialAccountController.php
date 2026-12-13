<?php

namespace App\Http\Controllers;

use App\Domain\Social\OAuthConnectService;
use App\Enums\Mode;
use App\Enums\SocialPlatform;
use App\Models\Campaign;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class SocialAccountController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing('creatorProfile');
        $accounts = $user->socialAccounts()->with('snapshots')->get();
        $latestByPlatform = $accounts->mapWithKeys(fn (SocialAccount $a) => [$a->platform->value => $a->latestSnapshot()]);

        $totalViews = $latestByPlatform->sum(fn ($s) => $s?->views_prev_30d ?? 0);
        $graph = $accounts->flatMap(fn (SocialAccount $a) => $a->snapshots)
            ->where('snapshot_date', '>=', today()->subDays(13))
            ->groupBy(fn ($s) => $s->snapshot_date->toDateString())
            ->map(fn ($day) => $day->sum('views_prev_30d'))
            ->sortKeys();

        // Brand mode: TrendScore is creator-only data (it lives on
        // CreatorProfile, no brand equivalent exists), so the page shows
        // the live-campaign count instead — the exact query from
        // DashboardController::brandRightNow().
        $isBrand = ($user->active_mode ?? Mode::Creator) === Mode::Brand;
        $liveCampaigns = $isBrand
            ? Campaign::where('user_id', $user->id)->where('status', 'open')->count()
            : 0;

        return view('social-accounts.index', [
            'accounts' => $accounts,
            'platforms' => SocialPlatform::cases(),
            'totalViews' => $totalViews,
            'graph' => $graph,
            'trendScore' => $user->creatorProfile?->trend_score ?? 0,
            'isBrand' => $isBrand,
            'liveCampaigns' => $liveCampaigns,
            'expiring' => $accounts->filter(fn (SocialAccount $a) => $a->needsReconnectReminder()),
            'needsReconnect' => $accounts->filter(fn (SocialAccount $a) => $a->needsReconnect()),
        ]);
    }

    public function connect(Request $request, string $platform, OAuthConnectService $service): RedirectResponse
    {
        $platform = SocialPlatform::from($platform);

        return redirect()->away($service->authorizationUrl($platform, $request->user()));
    }

    public function callback(Request $request, string $platform, OAuthConnectService $service): RedirectResponse
    {
        $platform = SocialPlatform::from($platform);

        // The creator declined or cancelled in the provider dialog:
        // nothing is stored, they just come back with a clean error.
        if ($request->query('error') !== null) {
            return redirect()->route('social-accounts.index')->withErrors(['connect' => "The {$platform->label()} connection was not completed. No account was connected — try again when you are ready."]);
        }

        try {
            $service->handleCallback(
                $platform,
                (string) $request->query('state', ''),
                (string) $request->query('code', ''),
                $request->user(),
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('social-accounts.index')->withErrors(['connect' => $e->getMessage()]);
        }

        return redirect()->route('social-accounts.index')->with('status', "{$platform->label()} connected.");
    }

    public function disconnect(Request $request, SocialAccount $socialAccount, OAuthConnectService $service): RedirectResponse
    {
        if (! $socialAccount->isOwnedBy($request->user())) {
            abort(403);
        }

        $service->disconnect($socialAccount, $request->user());

        return redirect()->route('social-accounts.index')->with('status', "{$socialAccount->platform->label()} disconnected. Your past snapshots are kept.");
    }
}
