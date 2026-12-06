<?php

namespace App\Http\Controllers\Referral;

use App\Http\Controllers\Controller;
use App\Models\ReferralClaim;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MyClaimsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $claims = ReferralClaim::query()
            ->where('claimant_user_id', $request->user()->id)
            ->with('brandProfile')
            ->latest()
            ->paginate(20);

        return view('referral.my-claims', ['claims' => $claims]);
    }
}
