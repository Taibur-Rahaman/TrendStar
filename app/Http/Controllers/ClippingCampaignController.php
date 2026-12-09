<?php

namespace App\Http\Controllers;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\RateFloorResolver;
use App\Http\Requests\StoreClippingCampaignRequest;
use App\Models\Campaign;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ClippingCampaignController extends Controller
{
    public function __construct(private readonly ClippingDealService $service) {}

    public function create(): View
    {
        return view('clipping.campaigns.create', [
            'categories' => config('trendstar.categories'),
            'floors' => collect(config('trendstar.categories'))->mapWithKeys(
                fn ($label, $key) => [$key => RateFloorResolver::floorFor($key)]
            ),
        ]);
    }

    public function store(StoreClippingCampaignRequest $request): RedirectResponse
    {
        $campaign = $this->service->createCampaign($request->user(), $request->clippingData());

        return redirect()->route('clipping.campaigns.show', $campaign)
            ->with('status', 'Clipping campaign posted. Only creators with a verified handle can apply.');
    }

    public function show(Campaign $campaign): View
    {
        abort_unless($campaign->isClipping(), 404);

        $campaign->load('owner.brandProfile')->loadCount('applications');

        return view('clipping.campaigns.show', [
            'campaign' => $campaign,
            'isOwner' => $campaign->isOwnedBy(request()->user()),
            'floorMinor' => RateFloorResolver::floorFor($campaign->category),
            'isVerifiedCreator' => request()->user()?->creatorProfile?->isVerified() ?? false,
        ]);
    }
}
