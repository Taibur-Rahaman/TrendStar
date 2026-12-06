<?php

namespace App\Http\Controllers\Referral;

use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Referral\ReferralService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MyCodeController extends Controller
{
    public function __invoke(Request $request, ReferralLedgerService $ledger, ReferralService $referral): View
    {
        $code = $ledger->issueCode($request->user());

        return view('referral.my-code', [
            'code' => $code,
            'shareLink' => $referral->shareLink($code->code),
        ]);
    }
}
