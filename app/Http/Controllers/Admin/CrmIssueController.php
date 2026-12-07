<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Crm\CrmIssueStatus;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CrmIssue;
use App\Services\Admin\AdminAudit;
use App\Services\Crm\CrmIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class CrmIssueController extends Controller
{
    public function index(Request $request): View
    {
        $issues = CrmIssue::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->input('priority')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->with(['brandProfile.user', 'deal', 'campaign'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.crm.index', [
            'issues' => $issues,
            'statuses' => CrmIssueStatus::ALL,
            'priorities' => CrmIssue::PRIORITIES,
            'categories' => CrmIssue::CATEGORIES,
        ]);
    }

    public function show(CrmIssue $issue): View
    {
        return view('admin.crm.show', [
            'issue' => $issue->load(['brandProfile.user', 'deal', 'campaign', 'comments.authorUser', 'comments.authorAdmin', 'history', 'assignedAdmin']),
            'comments' => $issue->comments()->with(['authorUser', 'authorAdmin'])->oldest()->get(),
            'allowed' => CrmIssueStatus::allowedFrom($issue->status),
            'admins' => Admin::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, CrmIssue $issue, CrmIssueService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', CrmIssueStatus::ALL)]]);

        try {
            $service->transition($issue, $data['status'], $admin, $request->input('note'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        AdminAudit::log($admin, 'crm.status', CrmIssue::class, $issue->id, ['status' => $data['status']], $request->ip());

        return redirect()->route('admin.crm.show', $issue)->with('status', 'Issue status updated.');
    }

    public function assign(Request $request, CrmIssue $issue): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate(['assigned_admin_id' => ['required', 'exists:admins,id']]);

        $issue->forceFill(['assigned_admin_id' => $data['assigned_admin_id']])->save();
        AdminAudit::log($admin, 'crm.assign', CrmIssue::class, $issue->id, ['assigned_admin_id' => $data['assigned_admin_id']], $request->ip());

        return redirect()->route('admin.crm.show', $issue)->with('status', 'Issue assigned.');
    }
}
