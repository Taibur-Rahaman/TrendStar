<?php

namespace App\Http\Controllers;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Clipping\RateFloorResolver;
use App\Http\Requests\StoreClippingCampaignRequest;
use App\Models\Campaign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ClippingCampaignController extends Controller
{
    public function __construct(private readonly ClippingDealService $service) {}

    /**
     * The signed-in brand's own clipping campaigns (newest first).
     * Brand mode only — the same rule as posting a campaign
     * (CampaignPolicy::create); a creator has no campaigns to list here.
     */
    public function index(): View
    {
        Gate::authorize('create', Campaign::class);

        $campaigns = request()->user()->campaigns()
            ->where('is_clipping', true)
            ->withCount('applications')
            ->latest()
            ->paginate(20);

        return view('clipping.campaigns.index', ['campaigns' => $campaigns]);
    }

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
        // clippingData() stores the source video before the campaign row
        // exists; clean it up if creation then fails (orphan sweep).
        $data = $request->clippingData();
        try {
            $campaign = $this->service->createCampaign($request->user(), $data);
        } catch (Throwable $e) {
            if (! empty($data['video_path'])) {
                Storage::disk('public')->delete($data['video_path']);
            }

            throw $e;
        }

        return redirect()->route('clipping.campaigns.show', $campaign)
            ->with('status', 'Clipping campaign posted. Only creators with a verified handle can apply.');
    }

    public function show(Campaign $campaign): View
    {
        abort_unless($campaign->isClipping(), 404);
        // Same visibility rule as the regular campaign page
        // (CampaignController::show): a paused/closed campaign is
        // owner-only, not public.
        abort_unless($campaign->isOpen() || $campaign->isOwnedBy(request()->user()), 404);

        $campaign->load('owner.brandProfile')->loadCount('applications');

        return view('clipping.campaigns.show', [
            'campaign' => $campaign,
            'isOwner' => $campaign->isOwnedBy(request()->user()),
            'floorMinor' => RateFloorResolver::floorFor($campaign->category),
            'isVerifiedCreator' => request()->user()?->creatorProfile?->isVerified() ?? false,
        ]);
    }
}
