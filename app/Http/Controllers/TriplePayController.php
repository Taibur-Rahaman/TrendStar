<?php

namespace App\Http\Controllers;

use App\Domain\TriplePay\AffiliateTracker;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Triple Pay: issue a creator's promo code for a deal's campaign. */
class TriplePayController extends Controller
{
    public function applyPromoCode(Request $request, Deal $deal, AffiliateTracker $tracker): RedirectResponse
    {
        abort_unless($deal->creator_user_id === auth()->id(), 403);
        abort_unless($deal->campaign_id !== null, 422, 'Promo codes need a campaign deal.');

        // M1: the commission rate is validated here (0–10000 bps = 0–100%)
        // and clamped again in the tracker and the calculator — a creator
        // must never be able to issue a code paying more than 100%.
        $data = $request->validate([
            'commission_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $code = $tracker->issueCode(
            $deal->creator_user_id,
            $deal->campaign_id,
            ($data['commission_bps'] ?? null) ?: null,
        );

        return redirect()->route('dashboard')
            ->with('status', "Your promo code for this campaign is {$code->code}.");
    }
}
