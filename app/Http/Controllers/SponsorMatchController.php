<?php

namespace App\Http\Controllers;

use App\Domain\Subscriptions\SponsorMatchService;
use App\Domain\Subscriptions\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Sponsor Premium Smart Match lists. Non-members see the upgrade page instead. */
class SponsorMatchController extends Controller
{
    public function index(Request $request, SponsorMatchService $service): View
    {
        $user = $request->user();

        if (! $user->hasActiveSubscription(SubscriptionPlan::SponsorPremium)) {
            return view('sponsor.upgrade');
        }

        $groups = $service->suggestionsFor($user);

        return view('sponsor.matches', [
            'primary' => $groups['primary'],
            'adjacent' => $groups['adjacent'],
        ]);
    }
}
