<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Referral\ReferralLedgerService;
use App\Http\Controllers\Controller;
use App\Models\ReferralPayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

        $ledger->aggregateMonthlyPayouts($data['period']);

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

        $ledger->markPayoutPaid(
            $payout,
            $data['payout_channel'],
            $data['external_reference'] ?? null,
            $request->user('admin'),
        );

        return redirect()->route('admin.referral.payouts.index')
            ->with('status', 'Payout marked paid.');
    }
}
