<?php

namespace App\Http\Controllers;

use App\Enums\Mode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Placeholder dashboards. Full Creator and Brand dashboards arrive in a later brief. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Brief 8c light view: joined through an invite link, no profile
        // and no deal yet, so only the invite area is open.
        if ($user->isInviteLight()) {
            return redirect()->route('invite.index');
        }

        return view('dashboard', [
            'user' => $user,
            'mode' => $user->active_mode ?? Mode::Creator,
            'myCampaigns' => $user->campaigns()->latest()->take(5)->get(),
            'myApplications' => $user->applications()->with('campaign')->latest()->take(5)->get(),
            // Brief 6: profile status for the dashboard profile card.
            'creatorProfile' => $user->creatorProfile()->first(),
            'brandProfile' => $user->brandProfile()->first(),
            'myDeals' => $user->dealsAsBrand()->orWhere('creator_user_id', $user->id)
                ->latest()->take(5)->get(),
        ]);
    }
}
