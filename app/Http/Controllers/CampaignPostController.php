<?php

namespace App\Http\Controllers;

use App\Enums\Mode;
use App\Http\Requests\StoreCampaignRequest;
use App\Models\Campaign;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CampaignPostController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Campaign::class);

        return view('campaigns.create', ['categories' => config('trendstar.categories')]);
    }

    public function store(StoreCampaignRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $campaign = $user->campaigns()->create([
            'title' => $data['title'],
            'brief' => $data['brief'] ?? null,
            'category' => $data['category'],
            'video_types' => $data['video_types'] ?? null,
            'deliverables' => $data['deliverables'] ?? [],
            'budget_min_minor' => $data['budget_min'] * 100,
            'budget_max_minor' => $data['budget_max'] * 100,
            'deadline' => $data['deadline'] ?? null,
            'addons' => $data['addons'] ?? null,
            'status' => 'open',
        ]);

        if (! $user->isInMode(Mode::Brand)) {
            $user->forceFill(['active_mode' => Mode::Brand])->save();
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Campaign posted.');
    }
}
