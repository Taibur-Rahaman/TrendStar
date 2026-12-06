<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Guest homepage: a marketplace, not a dashboard. Signed-in users can still open it. */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('home', [
            'campaigns' => Campaign::open()
                ->with('owner.brandProfile')
                ->withCount('applications')
                ->latest()
                ->take(3)
                ->get(),
            'openCampaignCount' => Campaign::open()->count(),
        ]);
    }
}
