<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Clipping\RateFloorResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\FlagClippingDealRequest;
use App\Http\Requests\StoreRateFloorRequest;
use App\Models\ClippingDeal;
use App\Models\ClippingRateFloor;
use App\Services\Admin\AdminAudit;
use App\Services\Ops\SchedulerHeartbeat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClippingAdminController extends Controller
{
    /** Brief 8b #64: rate-floor page. */
    public function floors(): View
    {
        $categories = (array) config('trendstar.categories', []);

        return view('admin.clipping.floors', [
            'rows' => collect($categories)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'floor_minor' => RateFloorResolver::floorFor($key),
                'override' => ClippingRateFloor::query()->where('category', $key)->exists(),
            ])->values(),
        ]);
    }

    /**
     * Brief 8b #65: fake-view / video-deleted flag page.
     *
     * E3 (admin79 re-audit): the same page is also the read-only
     * visibility surface for the nightly clipping automation —
     * trendstar:refresh-clipping-views (records API snapshots) and
     * trendstar:clipping-hold-check (writes only the fake-view /
     * video-deleted flags below). Everything shown is data those jobs
     * already store: each deal's latest snapshot (views, source, read
     * time), counted views, hold state from the parent deal, and the
     * two jobs' scheduler heartbeats. The hold-check records no
     * per-deal pass timestamp, so its per-deal result is shown as the
     * stored flag state, never as a fabricated "last checked" time.
     */
    public function flags(Request $request): View
    {
        $deals = ClippingDeal::query()
            ->with(['deal', 'campaign', 'latestSnapshot'])
            ->withCount('snapshots')
            ->when($request->query('show') === 'flagged', fn ($q) => $q->where(fn ($w) => $w->where('fake_view_flagged', true)->orWhereNotNull('video_deleted_at')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $heartbeats = SchedulerHeartbeat::all();

        return view('admin.clipping.flags', [
            'deals' => $deals,
            'automation' => [
                'trendstar:refresh-clipping-views' => $heartbeats['trendstar:refresh-clipping-views'] ?? null,
                'trendstar:clipping-hold-check' => $heartbeats['trendstar:clipping-hold-check'] ?? null,
            ],
        ]);
    }

    /** Admin sets the minimum rate per category per 1,000 views. */
    public function storeFloor(StoreRateFloorRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $old = RateFloorResolver::floorFor($data['category']);

        ClippingRateFloor::updateOrCreate(
            ['category' => $data['category']],
            ['rate_per_1000_minor' => (int) $data['rate_per_1000'] * 100],
        );

        AdminAudit::log($request->user('admin'), 'clipping.rate_floor', ClippingRateFloor::class, null, [
            $data['category'] => [$old, (int) $data['rate_per_1000'] * 100],
        ], $request->ip());

        $target = $request->input('return') === 'floors' ? route('admin.clipping.floors') : route('admin.dashboard');

        return redirect()->to($target)
            ->with('status', 'Minimum rate for '.$data['category'].' set to BDT '.number_format((int) $data['rate_per_1000'], 2).' per 1,000 views.');
    }

    /** Admin-only: flag fake views (blocks finalize + release) and/or mark the video deleted. */
    public function flag(FlagClippingDealRequest $request, ClippingDeal $clipping): RedirectResponse
    {
        $data = $request->validated();
        $before = ['fake_view_flagged' => (bool) $clipping->fake_view_flagged, 'video_deleted_at' => $clipping->video_deleted_at?->toDateTimeString()];

        $clipping->forceFill([
            'fake_view_flagged' => (bool) $data['fake_view_flagged'],
            'video_deleted_at' => $data['video_deleted_at'] ?? $clipping->video_deleted_at,
        ])->save();

        AdminAudit::log($request->user('admin'), 'clipping.flag', ClippingDeal::class, $clipping->id, [
            'before' => $before,
            'after' => ['fake_view_flagged' => (bool) $clipping->fake_view_flagged, 'video_deleted_at' => $clipping->video_deleted_at?->toDateTimeString()],
        ], $request->ip());

        if ($request->input('return') === 'flags') {
            return redirect()->route('admin.clipping.flags')->with('status', 'Clipping deal updated.');
        }

        return redirect()->route('clipping.deals.show', $clipping->deal)
            ->with('status', 'Clipping deal updated.');
    }
}
