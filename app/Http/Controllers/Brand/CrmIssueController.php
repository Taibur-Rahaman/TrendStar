<?php

namespace App\Http\Controllers\Brand;

use App\Domain\Crm\CrmIssueStatus;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\CrmIssue;
use App\Models\Deal;
use App\Services\Crm\CrmIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class CrmIssueController extends Controller
{
    public function index(Request $request): View
    {
        $brand = $this->brandProfile($request);
        if (! $brand) {
            return view('brand.crm.no-profile');
        }

        $issues = CrmIssue::where('brand_profile_id', $brand->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->input('priority')))
            ->when($request->filled('deal_id'), fn ($q) => $q->where('deal_id', $request->integer('deal_id')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('brand.crm.index', [
            'brand' => $brand,
            'issues' => $issues,
            'statuses' => CrmIssueStatus::ALL,
            'categories' => CrmIssue::CATEGORIES,
            'priorities' => CrmIssue::PRIORITIES,
        ]);
    }

    public function create(Request $request): View
    {
        $brand = $this->brandProfile($request);
        if (! $brand) {
            return view('brand.crm.no-profile');
        }

        return view('brand.crm.create', [
            'brand' => $brand,
            'deals' => Deal::where('brand_user_id', $request->user()->id)->latest()->get(),
            'campaigns' => $request->user()->campaigns()->latest()->get(),
            'creators' => CreatorProfile::orderBy('display_name')->get(),
            'categories' => CrmIssue::CATEGORIES,
            'priorities' => CrmIssue::PRIORITIES,
        ]);
    }

    public function store(Request $request, CrmIssueService $service): RedirectResponse
    {
        $brand = $this->brandProfile($request);
        if (! $brand) {
            return redirect()->route('brand.crm.index');
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'category' => ['required', 'in:'.implode(',', CrmIssue::CATEGORIES)],
            'priority' => ['required', 'in:'.implode(',', CrmIssue::PRIORITIES)],
            'deal_id' => ['nullable', 'exists:deals,id'],
            'campaign_id' => ['nullable', 'exists:campaigns,id'],
            'creator_profile_id' => ['nullable', 'exists:creator_profiles,id'],
        ]);

        // A linked deal or campaign must belong to this brand.
        if (! empty($data['deal_id'])) {
            $deal = Deal::find($data['deal_id']);
            if ($deal->brand_user_id !== $request->user()->id) {
                return back()->withErrors(['deal_id' => 'That deal does not belong to your brand.'])->withInput();
            }
        }
        if (! empty($data['campaign_id'])) {
            $campaign = Campaign::find($data['campaign_id']);
            if ($campaign->user_id !== $request->user()->id) {
                return back()->withErrors(['campaign_id' => 'That campaign does not belong to your brand.'])->withInput();
            }
        }

        $issue = $service->create($brand, $request->user(), $data);

        return redirect()->route('brand.crm.show', $issue)->with('status', 'Your issue was created. Our team will reply here.');
    }

    public function show(Request $request, CrmIssue $issue): View
    {
        $this->authorize('view', $issue);

        return view('brand.crm.show', [
            'issue' => $issue->load(['comments.authorUser', 'comments.authorAdmin', 'history', 'deal', 'campaign']),
            'comments' => $issue->visibleComments()->with(['authorUser', 'authorAdmin'])->oldest()->get(),
            'canClose' => in_array($issue->status, [CrmIssueStatus::OPEN, CrmIssueStatus::RESOLVED], true),
        ]);
    }

    public function update(Request $request, CrmIssue $issue, CrmIssueService $service): RedirectResponse
    {
        $this->authorize('update', $issue);

        $data = $request->validate(['status' => ['required', 'in:closed,in_progress']]);

        // Brands may only close an issue, or reopen a resolved one.
        if ($data['status'] === 'in_progress' && $issue->status !== CrmIssueStatus::RESOLVED) {
            return back()->withErrors(['status' => 'Only a resolved issue can be reopened.']);
        }

        try {
            $service->transition($issue, $data['status'], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()->route('brand.crm.show', $issue)->with('status', 'Issue updated.');
    }

    private function brandProfile(Request $request): ?BrandProfile
    {
        return BrandProfile::where('user_id', $request->user()->id)->first();
    }
}
