<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\ReferralPartnerHistory;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralPartnerController extends Controller
{
    /** Admin-only. Partner assignment is never set by the brand owner. */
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

    public function store(Request $request): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate([
            'brand_profile_id' => ['required', 'exists:brand_profiles,id'],
            'partner_user_id' => ['required', 'exists:users,id'],
            'partner_role' => ['required', 'in:first_referrer,position_holder'],
            'from_date' => ['required', 'date'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ]);

        // Close the currently open row for this brand + role; the change
        // applies only to deals after from_date and never resets the
        // first-deal rate (it follows the brand's completed-deal count).
        ReferralPartnerHistory::where('brand_profile_id', $data['brand_profile_id'])
            ->where('partner_role', $data['partner_role'])
            ->whereNull('to_date')
            ->update(['to_date' => $data['from_date']]);

        $row = ReferralPartnerHistory::create([
            'brand_profile_id' => $data['brand_profile_id'],
            'partner_user_id' => $data['partner_user_id'],
            'partner_role' => $data['partner_role'],
            'from_date' => $data['from_date'],
            'changed_by_admin_id' => $admin->id,
            'change_reason' => $data['change_reason'] ?? null,
        ]);

        AdminAudit::log($admin, 'partner.assign', ReferralPartnerHistory::class, $row->id, [
            'brand_profile_id' => $data['brand_profile_id'],
            'partner_role' => $data['partner_role'],
        ], $request->ip());

        return redirect()->route('admin.partners.index')->with('status', 'Partner assigned. Past deals keep their original partner.');
    }
}
