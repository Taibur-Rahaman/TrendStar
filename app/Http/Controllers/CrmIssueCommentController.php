<?php

namespace App\Http\Controllers;

use App\Models\BrandProfile;
use App\Models\CrmIssue;
use App\Services\Admin\AdminAudit;
use App\Services\Crm\CrmIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CrmIssueCommentController extends Controller
{
    public function store(Request $request, CrmIssue $issue, CrmIssueService $service): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);

        // Admins arrive on the admin guard; authorize() resolves the web
        // guard, so admin access is checked here directly instead.
        $admin = auth('admin')->user();
        if ($admin) {
            $service->addComment($issue, $admin, $data['body'], (bool) ($data['is_internal'] ?? false));
            AdminAudit::log($admin, 'crm.comment', CrmIssue::class, $issue->id, [
                'is_internal' => (bool) ($data['is_internal'] ?? false),
            ], $request->ip());

            return redirect()->route('admin.crm.show', $issue)->with('status', 'Reply added.');
        }

        $this->authorize('comment', $issue);

        $service->addComment($issue, $request->user(), $data['body'], false);

        $brandUserId = BrandProfile::where('id', $issue->brand_profile_id)->value('user_id');
        $route = $brandUserId === $request->user()->id
            ? route('brand.crm.show', $issue)
            : route('creator.crm.show', $issue);

        return redirect()->to($route)->with('status', 'Reply added.');
    }
}
