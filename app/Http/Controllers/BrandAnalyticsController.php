<?php

namespace App\Http\Controllers;

use App\Domain\Brands\BrandAnalytics;
use App\Domain\Subscriptions\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Brand Pro analytics. Non-Pro brands see the upgrade page instead. */
class BrandAnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        if (! $user->hasActiveSubscription(SubscriptionPlan::BrandPro)) {
            return view('brand.analytics-upgrade');
        }

        return view('brand.analytics', [
            'analytics' => BrandAnalytics::for($user)->toArray(),
        ]);
    }
}
