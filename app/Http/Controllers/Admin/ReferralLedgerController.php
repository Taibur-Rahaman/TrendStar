<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Referral\ReferralLedgerService as DomainReferralLedgerService;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\ReferralLedger;
use App\Models\ReferralPartnerHistory;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\ReferralLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralLedgerController extends Controller
{
    /** Admin-only. These rows never appear on brand or creator screens. */
    public function index(): View
    {
        return view('admin.ledger.index', [
            'rows' => ReferralLedger::with(['deal', 'brandProfile', 'firstReferrer', 'positionHolder'])->latest()->paginate(20),
        ]);
    }

    public function show(ReferralLedger $ledger): View
    {
        return view('admin.ledger.index', [
            'rows' => ReferralLedger::with(['deal', 'brandProfile', 'firstReferrer', 'positionHolder'])->latest()->paginate(20),
            'selected' => $ledger->load(['deal', 'brandProfile', 'firstReferrer', 'positionHolder']),
        ]);
    }

    public function markPaid(ReferralLedger $ledger, ReferralLedgerService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $service->markPaid($ledger, $admin);

        return redirect()->route('admin.ledger.index')->with('status', 'Ledger row marked as paid.');
    }

    /** Current partner arrangement for one brand, with its history (Lane G). */
    public function partner(BrandProfile $brand): View
    {
        $brand->load(['user', 'firstReferrer', 'positionHolder']);

        $history = ReferralPartnerHistory::query()
            ->where('brand_profile_id', $brand->id)
            ->with(['partner', 'previousPartner', 'changedBy'])
            ->latest()
            ->paginate(20);

        return view('admin.referral.partner', [
            'brand' => $brand,
            'history' => $history,
        ]);
    }

    /**
     * Admin-only partner change (Lane G). The rate is untouched (it
     * follows the brand's completed-deal count, so a change never resets
     * the first-deal rate); the old partner keeps what they already
     * earned and a history row is written.
     */
    public function reassignPartner(Request $request, BrandProfile $brand, DomainReferralLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'partner_user_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $previous = $brand->current_position_holder_user_id;

        $ledger->reassignPositionHolder(
            $brand,
            User::findOrFail($data['partner_user_id']),
            $request->user('admin'),
            $data['reason'] ?? null,
        );

        AdminAudit::log($request->user('admin'), 'referral.partner_reassign', BrandProfile::class, $brand->id, [
            'position_holder_user_id' => [$previous, (int) $data['partner_user_id']],
            'reason' => $data['reason'] ?? null,
        ], $request->ip());

        return redirect()->route('admin.referral.partner.show', $brand)
            ->with('status', 'Position holder updated. Past amounts are unchanged.');
    }
}
