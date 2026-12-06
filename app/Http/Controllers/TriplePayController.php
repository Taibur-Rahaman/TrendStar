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

        $code = $tracker->issueCode(
            $deal->creator_user_id,
            $deal->campaign_id,
            $request->integer('commission_bps') ?: null,
        );

        return redirect()->route('dashboard')
            ->with('status', "Your promo code for this campaign is {$code->code}.");
    }
}
