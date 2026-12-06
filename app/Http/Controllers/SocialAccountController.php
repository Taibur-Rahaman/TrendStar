<?php

namespace App\Http\Controllers;

use App\Domain\Social\OAuthConnectService;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use InvalidArgumentException;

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

        return view('social-accounts.index', [
            'accounts' => $accounts,
            'platforms' => SocialPlatform::cases(),
            'totalViews' => $totalViews,
            'graph' => $graph,
            'trendScore' => $user->creatorProfile?->trend_score ?? 0,
            'expiring' => $accounts->filter(fn (SocialAccount $a) => $a->needsReconnectReminder()),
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

        try {
            $service->handleCallback(
                $platform,
                (string) $request->query('state', ''),
                (string) $request->query('code', ''),
                $request->user(),
            );
        } catch (InvalidArgumentException $e) {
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
