<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\ReferralPartnerHistory;
use Illuminate\View\View;

class ReferralPartnerController extends Controller
{
    /**
     * Admin-only, read-only partner history (#63).
     *
     * Partner changes happen in exactly one place: the per-brand page
     * (ReferralLedgerController::reassignPartner), which updates the
     * brand's current position holder that referral money reads, writes
     * history, and audit-logs. The former POST /admin/partners assign
     * endpoint was removed in the #61/#62 reconciliation because it wrote
     * history only and could diverge from the partner actually paid.
     * Partner assignment is never set by the brand owner.
     */
    public function index(): View
    {
        return view('admin.partners.index', [
            'brands' => BrandProfile::with('user')->orderBy('company_name')->paginate(20),
            'history' => ReferralPartnerHistory::with(['brandProfile', 'partner', 'changedBy'])->latest()->paginate(20, ['*'], 'history_page'),
        ]);
    }

    public function show(BrandProfile $brand): View
    {
        return view('admin.partners.index', [
            'brands' => BrandProfile::with('user')->orderBy('company_name')->paginate(20),
            'history' => ReferralPartnerHistory::where('brand_profile_id', $brand->id)->with(['brandProfile', 'partner', 'changedBy'])->latest()->paginate(20, ['*'], 'history_page'),
            'selectedBrand' => $brand,
        ]);
    }
}
