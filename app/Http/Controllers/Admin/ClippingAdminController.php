<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FlagClippingDealRequest;
use App\Http\Requests\StoreRateFloorRequest;
use App\Models\ClippingDeal;
use App\Models\ClippingRateFloor;
use Illuminate\Http\RedirectResponse;

class ClippingAdminController extends Controller
{
    /** Admin sets the minimum rate per category per 1,000 views. */
    public function storeFloor(StoreRateFloorRequest $request): RedirectResponse
    {
        $data = $request->validated();

        ClippingRateFloor::updateOrCreate(
            ['category' => $data['category']],
            ['rate_per_1000_minor' => (int) $data['rate_per_1000'] * 100],
        );

        return redirect()->route('admin.dashboard')
            ->with('status', 'Minimum rate for '.$data['category'].' set to BDT '.number_format((int) $data['rate_per_1000'], 2).' per 1,000 views.');
    }

    /** Admin-only: flag fake views (blocks finalize + release) and/or mark the video deleted. */
    public function flag(FlagClippingDealRequest $request, ClippingDeal $clipping): RedirectResponse
    {
        $data = $request->validated();

        $clipping->forceFill([
            'fake_view_flagged' => (bool) $data['fake_view_flagged'],
            'video_deleted_at' => $data['video_deleted_at'] ?? $clipping->video_deleted_at,
        ])->save();

        return redirect()->route('clipping.deals.show', $clipping->deal)
            ->with('status', 'Clipping deal updated.');
    }
}
