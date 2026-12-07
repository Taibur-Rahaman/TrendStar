<?php

namespace App\Http\Controllers\Invite;

use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Referral\ReferralService;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\EnrollmentBonus;
use App\Models\ReferralCode;
use App\Models\ReferralLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Brief 8c: the in-account "Invite & Earn" area, both modes.
 *
 * Read-only over the existing ledger: amounts come from the rows
 * ReferralLedgerService already wrote. Nothing here computes a rate or
 * a share. The page never prints the words the hidden programme avoids.
 */
class InviteController extends Controller
{
    public function show(Request $request, ReferralLedgerService $ledger, ReferralService $links): View
    {
        $user = $request->user();
        $code = $ledger->issueCode($user);

        $rows = ReferralLedger::query()
            ->where(fn ($q) => $q->where('first_referrer_user_id', $user->id)->orWhere('position_holder_user_id', $user->id))
            ->with('brandProfile')
            ->latest('id')
            ->get();

        $mine = fn (ReferralLedger $row) => ((int) $row->first_referrer_user_id === $user->id ? (int) $row->first_minor : 0)
            + ((int) $row->position_holder_user_id === $user->id ? (int) $row->position_minor : 0);

        $unpaid = (int) $rows->where('status', ReferralLedger::STATUS_PENDING)->sum($mine);
        $paid = (int) $rows->where('status', ReferralLedger::STATUS_PAID)->sum($mine);

        $brands = BrandProfile::query()
            ->where(fn ($q) => $q->where('current_first_referrer_user_id', $user->id)->orWhere('current_position_holder_user_id', $user->id))
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'created_at']);

        $perBrand = $brands->map(fn (BrandProfile $brand) => [
            'name' => $brand->company_name,
            'since' => $brand->created_at,
            'deals' => $rows->where('brand_profile_id', $brand->id)->count(),
            'earned' => (int) $rows->where('brand_profile_id', $brand->id)->sum($mine),
        ]);

        $invitedBy = null;
        if ($user->signupInviteCode()) {
            $invitedBy = ReferralCode::query()->where('code', $user->signupInviteCode())->with('user')->first()?->user?->name;
        }

        $bonusMinor = (int) config('referral.enrollment_bonus_minor', 0);

        return view('invite.show', [
            'code' => $code->code,
            'shareUrl' => $links->shareLink($code->code),
            'unpaid' => $unpaid,
            'paid' => $paid,
            'invitedBy' => $invitedBy,
            'brandCount' => $brands->count(),
            'perBrand' => $perBrand,
            'recent' => $rows->take(10)->map(fn (ReferralLedger $row) => [
                'brand' => $row->brandProfile?->company_name ?? '—',
                'date' => $row->finalised_at ?? $row->created_at,
                'amount' => $mine($row),
                'paid' => $row->status === ReferralLedger::STATUS_PAID,
            ]),
            'bonusMinor' => $bonusMinor,
            'bonusRows' => EnrollmentBonus::query()->where('referrer_user_id', $user->id)->with('brandProfile')->latest('id')->get(),
            'light' => $user->isInviteLight(),
            'currency' => (string) config('trendstar.default_currency', 'BDT'),
        ]);
    }

    /**
     * The neutral share link: APP_URL/{CODE}. Records the code in the
     * session for the existing signup flow (BrandProfile binds it, and
     * registration stores it on the user), then sends the visitor on.
     */
    public function visit(string $code, ReferralLedgerService $ledger): RedirectResponse
    {
        $found = $ledger->findCode($code);

        if ($found === null || ! $found->isActive()) {
            return redirect()->route('home');
        }

        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
        }

        session(['signup_referral_code' => $found->code]);

        return redirect()->route('register');
    }
}
