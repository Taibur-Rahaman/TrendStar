<?php

namespace App\Http\Controllers;

use App\Models\EscrowHold;
use App\Models\Payout;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Brief 6: wallet overview built from the existing escrow and payout records.
 * Creator side: payouts in the 7-day hold, ready, and paid.
 * Brand side: money held in escrow on the brand's deals.
 * Each row links to the existing per-deal payout or deal page.
 */
class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $payouts = Payout::query()
            ->where('user_id', $user->id)
            ->with('deal')
            ->latest()
            ->take(25)
            ->get();

        $escrow = EscrowHold::query()
            ->whereHas('deal', fn ($q) => $q->where('brand_user_id', $user->id))
            ->with('deal')
            ->latest()
            ->take(25)
            ->get();

        return view('wallet.index', [
            'payouts' => $payouts,
            'escrow' => $escrow,
            'totals' => [
                'in_hold' => (int) Payout::where('user_id', $user->id)->where('status', 'held')->sum('amount_minor'),
                'ready' => (int) Payout::where('user_id', $user->id)->whereIn('status', ['ready', 'processing'])->sum('amount_minor'),
                'paid' => (int) Payout::where('user_id', $user->id)->where('status', 'paid')->sum('amount_minor'),
                'escrow_held' => (int) EscrowHold::whereHas('deal', fn ($q) => $q->where('brand_user_id', $user->id))
                    ->whereIn('status', ['held', 'in_payout_hold', 'disputed'])->sum('amount_minor'),
            ],
        ]);
    }
}
