<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Models\CrmIssue;
use App\Models\CreatorProfile;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CrmIssueController extends Controller
{
    public function index(Request $request): View
    {
        $profile = CreatorProfile::where('user_id', $request->user()->id)->first();

        $issues = CrmIssue::query()
            ->when($profile, fn ($q) => $q->where('creator_profile_id', $profile->id))
            ->orWhereHas('deal', fn ($q) => $q->where('creator_user_id', $request->user()->id))
            ->latest()
            ->paginate(20);

        return view('creator.crm.index', [
            'profile' => $profile,
            'issues' => $issues,
        ]);
    }

    public function show(CrmIssue $issue): View
    {
        $this->authorize('view', $issue);

        return view('creator.crm.show', [
            'issue' => $issue->load(['comments.authorUser', 'comments.authorAdmin', 'history', 'deal', 'campaign']),
            'comments' => $issue->visibleComments()->with(['authorUser', 'authorAdmin'])->oldest()->get(),
        ]);
    }
}
