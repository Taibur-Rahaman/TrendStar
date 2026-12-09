<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public function index(Request $request): View
    {
        $category = $request->string('category')->toString() ?: null;
        $q = $request->string('q')->toString() ?: null;
        $budgetMax = $request->integer('budget_max') ?: null;

        return view('campaigns.index', [
            'campaigns' => Campaign::open()
                ->when($category, fn ($query) => $query->where('category', $category))
                ->when($q, function ($query) use ($q) {
                    $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                    $query->where(fn ($sub) => $sub->where('title', 'like', $like)->orWhere('brief', 'like', $like));
                })
                ->when($budgetMax, fn ($query) => $query->where('budget_max_minor', '<=', $budgetMax * 100))
                ->with('owner.brandProfile')
                ->withCount('applications')
                ->featuredFirst()
                ->latest()
                ->paginate(12)
                ->withQueryString(),
            'category' => $category,
            'q' => $q,
            'budget_max' => $budgetMax,
        ]);
    }

    public function show(Request $request, Campaign $campaign): View
    {
        abort_unless($campaign->isOpen() || $campaign->isOwnedBy($request->user()), 404);

        $campaign->load('owner.brandProfile')->loadCount('applications');

        $applications = $campaign->isOwnedBy($request->user())
            ? $campaign->applications()->with('creator')->latest()->get()
            : collect();

        $canApply = $request->user()?->can('apply', $campaign) ?? false;
        $applyDenial = $request->user() ? Gate::inspect('apply', $campaign)->message() : null;

        // A clipping campaign never takes applications through the regular
        // form (fixed per-1,000-views rate + verified creators only, both
        // enforced on the clipping page). Owners keep their management view.
        if ($campaign->isClipping() && ! $campaign->isOwnedBy($request->user())) {
            $canApply = false;
            $applyDenial = 'This is a clipping campaign. Only creators with a verified handle can apply — see the clipping campaign page to apply.';
        }

        return view('campaigns.show', [
            'campaign' => $campaign,
            'isOwner' => $campaign->isOwnedBy($request->user()),
            'canApply' => $canApply,
            'applyDenial' => $applyDenial,
            'applications' => $applications,
        ]);
    }
}
