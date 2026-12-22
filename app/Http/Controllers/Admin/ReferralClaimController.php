<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Referral\ClaimService;
use App\Http\Controllers\Controller;
use App\Models\ReferralClaim;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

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
        try {
            $claims->verify($claim, $request->user('admin'), $request->boolean('brand_owner_confirmed'));
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.referral.claims.index')->withErrors(['claim' => $e->getMessage()]);
        }
        AdminAudit::log($request->user('admin'), 'referral.claim_verify', ReferralClaim::class, $claim->id, [
            'status' => $claim->fresh()?->status,
            'brand_owner_confirmed' => $request->boolean('brand_owner_confirmed'),
        ], $request->ip());

        return redirect()->route('admin.referral.claims.index')
            ->with('status', 'Claim checked.');
    }

    public function reject(Request $request, ReferralClaim $claim, ClaimService $claims): RedirectResponse
    {
        try {
            $claims->reject($claim, $request->user('admin'));
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.referral.claims.index')->withErrors(['claim' => $e->getMessage()]);
        }
        AdminAudit::log($request->user('admin'), 'referral.claim_reject', ReferralClaim::class, $claim->id, [
            'status' => $claim->fresh()?->status,
        ], $request->ip());

        return redirect()->route('admin.referral.claims.index')
            ->with('status', 'Claim rejected.');
    }
}
