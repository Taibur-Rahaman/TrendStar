<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Referral\ClaimService;
use App\Http\Controllers\Controller;
use App\Models\ReferralClaim;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralClaimController extends Controller
{
    public function index(): View
    {
        $claims = ReferralClaim::query()
            ->with(['brandProfile', 'claimant', 'verifiedBy'])
            ->latest()
            ->paginate(25);

        return view('admin.referral.claims', ['claims' => $claims]);
    }

    public function verify(Request $request, ReferralClaim $claim, ClaimService $claims): RedirectResponse
    {
        $claims->verify($claim, $request->user('admin'), $request->boolean('brand_owner_confirmed'));

        return redirect()->route('admin.referral.claims.index')
            ->with('status', 'Claim checked.');
    }

    public function reject(Request $request, ReferralClaim $claim, ClaimService $claims): RedirectResponse
    {
        $claims->reject($claim, $request->user('admin'));

        return redirect()->route('admin.referral.claims.index')
            ->with('status', 'Claim rejected.');
    }
}
