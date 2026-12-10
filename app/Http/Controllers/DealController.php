<?php

namespace App\Http\Controllers;

use App\Domain\Money\CommissionCalculator;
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

        // Display-only projection: the fee/share is only finalised at draft
        // approval (EscrowService::finaliseApproval), so pre-approval deals
        // still store 0. Project the split for a 1st-of-month deal (no
        // cashback) and label it Estimated — never stored, never final.
        $estimatedSplit = null;
        if ($deal->approved_at === null
            && in_array($deal->status, ['awaiting_escrow', 'funded', 'draft_submitted'], true)
            && (int) $deal->commission_minor === 0
            && (int) $deal->creator_net_minor === 0
        ) {
            $estimatedSplit = CommissionCalculator::fromConfig()->split((int) $deal->amount_minor, 1);
        }

        return view('deals.show', [
            'deal' => $deal,
            'estimatedSplit' => $estimatedSplit,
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
