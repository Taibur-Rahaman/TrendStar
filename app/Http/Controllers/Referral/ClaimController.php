<?php

namespace App\Http\Controllers\Referral;

use App\Domain\Referral\ClaimService;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClaimController extends Controller
{
    public function create(Request $request): View
    {
        $brand = $request->query('brand') !== null
            ? BrandProfile::find($request->query('brand'))
            : null;

        return view('referral.claim-form', ['brand' => $brand]);
    }

    public function store(Request $request, ClaimService $claims): RedirectResponse
    {
        $data = $request->validate([
            'brand_profile_id' => ['required', 'integer', 'exists:brand_profiles,id'],
            'claimant_name' => ['required', 'string', 'max:120'],
            'claimant_phone' => ['nullable', 'string', 'max:32'],
        ]);

        $brand = BrandProfile::findOrFail($data['brand_profile_id']);

        // The brand's own owner cannot claim to have brought themself
        // here. ClaimService::submit() enforces the same rule.
        abort_unless((int) $brand->user_id !== (int) $request->user()->id, 403, 'You cannot claim your own brand.');

        $claims->submit($brand, $request->user(), [
            'claimant_name' => $data['claimant_name'],
            'claimant_phone' => $data['claimant_phone'] ?? null,
        ]);

        return redirect()->route('referral.my-claims')
            ->with('status', 'Thanks — your note is with the team for a check.');
    }
}
