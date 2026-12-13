<?php

namespace App\Http\Controllers;

use App\Domain\Clipping\ClippingDealService;
use App\Http\Requests\RecordViewSnapshotRequest;
use App\Models\ClippingDeal;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;

class ClippingSnapshotController extends Controller
{
    public function __construct(private readonly ClippingDealService $service) {}

    /**
     * Record a view snapshot. This endpoint IS manual entry, so the source
     * is always forced to 'manual' — a direct POST must not be able to
     * claim 'api'. The API path goes through ClippingViewRefreshService,
     * which records snapshots with source 'api' (see
     * ClippingDealService::recordSnapshot()).
     */
    public function store(RecordViewSnapshotRequest $request, ClippingDeal $clipping): RedirectResponse
    {
        $deal = $clipping->deal;
        abort_unless((int) $deal->brand_user_id === (int) $request->user()->id, 403);

        $data = $request->validated();

        $this->service->recordSnapshot(
            $clipping,
            (int) $data['views_total'],
            'manual',
            isset($data['read_at']) ? Carbon::parse($data['read_at']) : null,
        );

        return redirect()->route('clipping.deals.show', $deal)
            ->with('status', 'View snapshot recorded.');
    }
}
