<?php

namespace App\Http\Controllers;

use App\Domain\Payments\EscrowService;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DealController extends Controller
{
    public function show(Request $request, Deal $deal): View
    {
        $this->authorize('view', $deal);

        $deal->load(['brand', 'creator', 'campaign', 'addons', 'milestones', 'deliverables', 'conversation.messages.user', 'escrowHolds', 'payouts.method', 'reviews.reviewer', 'whitelistingLicenses']);

        return view('deals.show', [
            'deal' => $deal,
            'user' => $request->user(),
            'visibleReviews' => $deal->reviews->where('is_visible', true)->whereNull('removed_at'),
            'myReview' => $deal->reviews->firstWhere('reviewer_id', $request->user()->id),
        ]);
    }

    public function fund(Request $request, Deal $deal, EscrowService $escrow): RedirectResponse
    {
        $this->authorize('fund', $deal);

        $gateway = $request->validate(['gateway' => ['nullable', 'string', 'in:sslcommerz,aamarpay,paystation']])['gateway'] ?? config('payments.default');
        $escrow->fund($deal, $gateway);

        return redirect()->route('deals.show', $deal)->with('status', 'Escrow funded. The creator can start work.');
    }
}
