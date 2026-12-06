<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\LiveAffiliateService;
use App\Models\LiveAffiliateSale;
use App\Models\LiveSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LiveAffiliateController extends Controller
{
    public function __construct(private readonly LiveAffiliateService $affiliate = new LiveAffiliateService) {}

    public function store(Request $request, LiveSession $liveSession): RedirectResponse
    {
        $data = $request->validate([
            'sale_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
        ]);

        $this->affiliate->recordSale($liveSession, $data['sale_amount'] * 100);

        return back()->with('status', 'Affiliate sale recorded. The creator net is held for 7 days.');
    }

    /** Public summary: final amounts only — the promo code is never returned. */
    public function show(LiveAffiliateSale $sale): JsonResponse
    {
        return response()->json(LiveAffiliateService::publicSummary($sale));
    }
}
