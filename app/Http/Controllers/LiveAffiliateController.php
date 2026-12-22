<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\LiveAffiliateService;
use App\Models\LiveAffiliateSale;
use App\Models\LiveSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LiveAffiliateController extends Controller
{
    public function __construct(private readonly LiveAffiliateService $affiliate = new LiveAffiliateService) {}

    public function store(Request $request, LiveSession $liveSession): RedirectResponse
    {
        // H1/M2: only the session's brand may record a sale — a sale credits
        // the creator, so anyone else recording one fabricates earnings.
        // The order reference is required and stored so settlement can later
        // reconcile the sale against a real order (no order system exists
        // yet to verify it against live).
        abort_unless((int) $liveSession->brand_user_id === (int) $request->user()->id, 403, 'Only the session brand can record a sale.');

        $data = $request->validate([
            'sale_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'order_reference' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->affiliate->recordSale($liveSession, $data['sale_amount'] * 100, $data['order_reference']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['order_reference' => $e->getMessage()])->withInput();
        }

        return back()->with('status', 'Affiliate sale recorded. The creator net is held for 7 days.');
    }

    /** Public summary: final amounts only — the promo code is never returned. */
    public function show(LiveAffiliateSale $sale): JsonResponse
    {
        return response()->json(LiveAffiliateService::publicSummary($sale));
    }
}
