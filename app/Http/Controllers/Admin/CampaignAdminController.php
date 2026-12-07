<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Brief 8a #69: pause / close / edit a campaign's title, deadline and
 * status. A paused or closed campaign drops out of Discover (Campaign::open
 * scope) and stops taking applications (CampaignPolicy::apply).
 */
class CampaignAdminController extends Controller
{
    public const STATUSES = ['open', 'paused', 'closed'];

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $campaigns = Campaign::query()
            ->with('owner')
            ->when($q !== '', fn ($query) => $query->where('title', 'like', "%{$q}%"))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.campaigns.index', ['campaigns' => $campaigns, 'q' => $q, 'status' => $status, 'statuses' => self::STATUSES]);
    }

    public function edit(Campaign $campaign): View
    {
        $campaign->load('owner');

        return view('admin.campaigns.edit', ['campaign' => $campaign, 'statuses' => self::statusesFor($campaign)]);
    }

    /** The three admin statuses, plus whatever the campaign holds now so a save never changes it by accident. */
    private static function statusesFor(Campaign $campaign): array
    {
        return array_values(array_unique(array_merge([(string) $campaign->status], self::STATUSES)));
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'deadline' => ['nullable', 'date'],
            'status' => ['required', 'in:'.implode(',', self::statusesFor($campaign))],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = [
            'title' => $campaign->title,
            'deadline' => $campaign->deadline?->toDateString(),
            'status' => $campaign->status,
        ];
        $after = [
            'title' => $data['title'],
            'deadline' => $data['deadline'] ?? null,
            'status' => $data['status'],
        ];

        $changes = [];
        foreach ($after as $key => $value) {
            if ($before[$key] !== $value) {
                $changes[$key] = [$before[$key], $value];
            }
        }

        if ($changes === []) {
            return back()->with('status', 'Nothing changed.');
        }

        $campaign->forceFill($after)->save();

        AdminAudit::log($request->user('admin'), 'campaign.update', Campaign::class, $campaign->id, $changes + ['reason' => $data['reason']], $request->ip());

        return redirect()->route('admin.campaigns.edit', $campaign)->with('status', 'Campaign updated.');
    }
}
