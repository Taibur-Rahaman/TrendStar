<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Deals\DraftService;
use App\Domain\Deals\PayoutRelease;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Deal;
use App\Models\WalletLedgerEntry;
use App\Services\Admin\DealAdminActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/** Brief 8a #66-68: admin deal controls (payment status, due releases, drafts, flags). */
class DealControlController extends Controller
{
    public function show(Deal $deal, DraftService $drafts): View
    {
        $deal->load(['brand', 'creator', 'campaign']);

        return view('admin.deals.show', [
            'deal' => $deal,
            'flagged' => $drafts->isFlagged($deal),
            // #39 etc.: why this deal's payout cannot release, if blocked.
            'payoutBlockReason' => PayoutRelease::blockReason($deal),
            'holds' => $deal->escrowHolds()->latest('id')->get(),
            'payouts' => $deal->payouts()->latest('id')->get(),
            'ledger' => WalletLedgerEntry::query()->where('deal_id', $deal->id)->latest('id')->limit(20)->get(),
            'targets' => collect(DealAdminActions::PAYMENT_STATUSES)
                ->filter(fn ($t) => in_array($deal->status, DealAdminActions::allowedFrom($t), true))
                ->values(),
            'history' => AdminAuditLog::query()
                ->where('target_type', Deal::class)->where('target_id', $deal->id)
                ->with(['admin' => fn ($q) => $q->withTrashed()])->latest('id')->limit(20)->get(),
        ]);
    }

    public function paymentStatus(Request $request, Deal $deal, DealAdminActions $actions): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', DealAdminActions::PAYMENT_STATUSES)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'confirm' => ['accepted'],
        ]);

        try {
            $actions->correctPaymentStatus($deal, $data['status'], $data['reason'], $request->user('admin'), $request->ip());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()->route('admin.deals.show', $deal)->with('status', 'Payment status set to '.$data['status'].'. A ledger entry was written.');
    }

    public function releaseDue(Request $request, DealAdminActions $actions): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $result = $actions->runDueReleases($request->user('admin'), $data['reason'], $request->ip());

        return back()->with('status', "Due releases run: {$result['holds']} hold(s) and {$result['payouts']} payout(s) released, {$result['deals']} deal(s) paid out.");
    }

    public function approveDraft(Request $request, Deal $deal, DealAdminActions $actions): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $actions->approveDraft($deal, $data['note'], $request->user('admin'), $request->ip());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        return redirect()->route('admin.deals.show', $deal)->with('status', 'Draft approved. The payout hold has started.');
    }

    public function rejectDraft(Request $request, Deal $deal, DealAdminActions $actions): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:500'],
            'fee_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        try {
            $actions->rejectDraft($deal, $data['note'], isset($data['fee_minor']) ? (int) $data['fee_minor'] : null, $request->user('admin'), $request->ip());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        return redirect()->route('admin.deals.show', $deal)->with('status', 'Draft sent back for changes.');
    }

    public function clearFlag(Request $request, Deal $deal, DealAdminActions $actions): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);

        $count = $actions->clearFlag($deal, $data['note'], $request->user('admin'), $request->ip());

        return redirect()->route('admin.deals.show', $deal)->with('status', "Flag cleared ({$count} report(s) closed).");
    }
}
