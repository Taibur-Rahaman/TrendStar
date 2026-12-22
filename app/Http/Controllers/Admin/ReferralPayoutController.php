<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Referral\ReferralLedgerService;
use App\Http\Controllers\Controller;
use App\Models\ReferralPayout;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class ReferralPayoutController extends Controller
{
    public function index(): View
    {
        $payouts = ReferralPayout::query()
            ->with('payee')
            ->latest('period_month')
            ->paginate(25);

        return view('admin.referral.payouts', ['payouts' => $payouts]);
    }

    public function aggregate(Request $request, ReferralLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $payouts = $ledger->aggregateMonthlyPayouts($data['period']);

        AdminAudit::log($request->user('admin'), 'referral.payout_aggregate', ReferralPayout::class, null, [
            'period' => $data['period'],
            'payouts' => $payouts->count(),
            'total_minor' => (int) $payouts->sum('total_minor'),
            'payout_hold_days' => (int) config('referral.payout_hold_days', 7),
        ], $request->ip());

        return redirect()->route('admin.referral.payouts.index')
            ->with('status', 'Monthly totals built for '.$data['period'].'.');
    }

    /**
     * Record a payout as paid. Channel + external reference only —
     * no gateway call is made here.
     */
    public function markPaid(Request $request, ReferralPayout $payout, ReferralLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'payout_channel' => ['required', 'string', 'in:'.implode(',', ReferralPayout::CHANNELS)],
            'external_reference' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $ledger->markPayoutPaid(
                $payout,
                $data['payout_channel'],
                $data['external_reference'] ?? null,
                $request->user('admin'),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.referral.payouts.index')
                ->withErrors(['payout' => $e->getMessage()]);
        }

        AdminAudit::log($request->user('admin'), 'referral.payout_mark_paid', ReferralPayout::class, $payout->id, [
            'payout_channel' => $data['payout_channel'],
            'external_reference' => $data['external_reference'] ?? null,
        ], $request->ip());

        return redirect()->route('admin.referral.payouts.index')
            ->with('status', 'Payout marked paid.');
    }
}
