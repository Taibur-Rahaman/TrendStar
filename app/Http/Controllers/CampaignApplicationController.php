<?php

namespace App\Http\Controllers;

use App\Domain\Deals\HireService;
use App\Enums\Mode;
use App\Http\Requests\HireRequest;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class CampaignApplicationController extends Controller
{
    public function store(Request $request, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('apply', $campaign);

        // Clipping campaigns take applications only through the clipping
        // flow (fixed per-1,000-views rate + bio-verified creators only).
        // The regular form would let any creator join with a free-form
        // rate and no verification check at all.
        if ($campaign->isClipping()) {
            return redirect()->route('clipping.campaigns.show', $campaign)
                ->withErrors(['apply' => 'This is a clipping campaign. Only creators with a verified handle can apply — verify your handle first, then apply from the clipping campaign page.']);
        }

        $data = $request->validate([
            'quoted_rate' => ['required', 'integer', 'min:100', 'max:100000000'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user();

        $application = $campaign->applications()->make([
            'quoted_rate_minor' => $data['quoted_rate'] * 100,
            'message' => $data['message'] ?? null,
        ]);
        $application->user_id = $user->id;
        $application->save();

        // Applying is creator work: make sure the account is in Creator mode afterwards.
        if (! $user->isInMode(Mode::Creator)) {
            $user->forceFill(['active_mode' => Mode::Creator])->save();
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Application sent. The brand will see your rate and message.');
    }

    public function shortlist(Request $request, Campaign $campaign, CampaignApplication $application): RedirectResponse
    {
        $this->authorize('manageApplications', $campaign);
        abort_unless($application->campaign_id === $campaign->id, 404);
        // A hired application must stay hired: flipping it back would let
        // hire run again and create a second deal for the same application.
        abort_if($application->status === 'hired', 422, 'This application was already hired.');
        $application->forceFill(['status' => 'shortlisted'])->save();

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Application shortlisted.');
    }

    public function reject(Request $request, Campaign $campaign, CampaignApplication $application): RedirectResponse
    {
        $this->authorize('manageApplications', $campaign);
        abort_unless($application->campaign_id === $campaign->id, 404);
        abort_if($application->status === 'hired', 422, 'This application was already hired.');
        $application->forceFill(['status' => 'rejected'])->save();

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Application rejected.');
    }

    public function hire(HireRequest $request, Campaign $campaign, CampaignApplication $application, HireService $hiring): RedirectResponse
    {
        abort_unless($application->campaign_id === $campaign->id, 404);
        try {
            $deal = $hiring->hire($application, $request->addons(), $request->input('milestone_mode', 'full_upfront'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['hire' => $e->getMessage()]);
        }

        return redirect()->route('deals.show', $deal)->with('status', 'Hired. Fund the escrow to start the deal.');
    }
}
