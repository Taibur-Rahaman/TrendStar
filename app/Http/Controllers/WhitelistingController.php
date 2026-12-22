<?php

namespace App\Http\Controllers;

use App\Domain\Whitelisting\WhitelistingService;
use App\Models\Deal;
use App\Models\WhitelistingLicense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Whitelisting: request a licence, then activate it in 1 click. */
class WhitelistingController extends Controller
{
    public function store(Request $request, Deal $deal, WhitelistingService $service): RedirectResponse
    {
        abort_unless($deal->brand_user_id === auth()->id(), 403);

        $data = $request->validate([
            'platform' => ['required', 'string'],
            'duration_days' => ['required', 'integer'],
            'is_exclusive' => ['sometimes', 'boolean'],
        ]);

        $license = $service->request(
            $deal,
            $data['platform'],
            (int) $data['duration_days'],
            (bool) ($data['is_exclusive'] ?? false),
        );

        return redirect()->route('dashboard')
            ->with('status', "Whitelisting requested for {$license->platform} ({$license->duration_days} days). Activate it when ready.");
    }

    public function activate(WhitelistingLicense $license, WhitelistingService $service): RedirectResponse
    {
        abort_unless($license->brand_user_id === auth()->id(), 403);

        try {
            $service->activate($license);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('dashboard')->withErrors(['whitelisting' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')
            ->with('status', "Whitelisting active until {$license->expires_at->format('Y-m-d')}.");
    }
}
