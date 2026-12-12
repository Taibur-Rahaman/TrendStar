<?php

namespace App\Http\Controllers;

use App\Domain\Clipping\ClippingDealService;
use App\Http\Requests\SubmitPostLinkRequest;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

class ClippingDealController extends Controller
{
    public function __construct(private readonly ClippingDealService $service) {}

    /**
     * The signed-in user's own clipping deals (newest first) — the brand
     * and the hired creator on each deal both see it; anyone else sees an
     * empty list, never another party's deal.
     */
    public function index(): View
    {
        $user = request()->user();

        $deals = Deal::where('source', 'clipping')
            ->where(fn ($query) => $query
                ->where('brand_user_id', $user->id)
                ->orWhere('creator_user_id', $user->id))
            ->with(['clippingDeal', 'campaign', 'brand', 'creator'])
            ->latest()
            ->paginate(20);

        return view('clipping.deals.index', ['deals' => $deals]);
    }

    /** Bio-verified creators only — the service enforces the verification check. */
    public function apply(Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->isClipping(), 404);
        Gate::authorize('apply', $campaign);

        try {
            $this->service->apply($campaign, request()->user(), request()->string('message')->toString() ?: null);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('clipping.campaigns.show', $campaign)
                ->withErrors(['apply' => $e->getMessage()]);
        }

        return redirect()->route('clipping.campaigns.show', $campaign)
            ->with('status', 'Application sent. The brand will see your verified handle and rate.');
    }

    /** Brand hires one applicant: Deal (source=clipping) + ClippingDeal. */
    public function hire(Campaign $campaign, CampaignApplication $application): RedirectResponse
    {
        abort_unless($campaign->isClipping(), 404);
        abort_unless($campaign->isOwnedBy(request()->user()), 403);
        abort_unless((int) $application->campaign_id === (int) $campaign->id, 404);

        try {
            $deal = $this->service->hire($campaign, $application);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('clipping.campaigns.show', $campaign)
                ->withErrors(['hire' => $e->getMessage()]);
        }

        return redirect()->route('clipping.deals.show', $deal)
            ->with('status', 'Creator hired. Fund the escrow budget so the creator can post the video.');
    }

    /** Brand funds escrow (no gateway charge in this lane — the gateway lane charges at fund). */
    public function fund(Deal $deal): RedirectResponse
    {
        abort_unless($deal->source === 'clipping', 404);
        abort_unless((int) $deal->brand_user_id === (int) request()->user()->id, 403);

        try {
            $this->service->fund($deal);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('clipping.deals.show', $deal)->withErrors(['fund' => $e->getMessage()]);
        }

        return redirect()->route('clipping.deals.show', $deal)
            ->with('status', 'Escrow funded. The creator can now post the video and submit the link.');
    }

    /** Creator posts the video on their own page and submits the link: the 30-day window starts. */
    public function submitPostLink(SubmitPostLinkRequest $request, Deal $deal): RedirectResponse
    {
        abort_unless($deal->source === 'clipping', 404);
        Gate::authorize('submitPost', $deal->clippingDeal);

        try {
            $this->service->submitPostLink($deal, $request->validated()['post_url']);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('clipping.deals.show', $deal)->withErrors(['post_url' => $e->getMessage()]);
        }

        return redirect()->route('clipping.deals.show', $deal)
            ->with('status', 'Post link submitted. The 30-day view window has started.');
    }

    public function show(Deal $deal): View
    {
        abort_unless($deal->source === 'clipping', 404);
        Gate::authorize('view', $deal->clippingDeal);

        $deal->load(['clippingDeal.snapshots', 'brand', 'creator']);

        return view('clipping.deals.show', [
            'deal' => $deal,
            'clipping' => $deal->clippingDeal,
        ]);
    }
}
