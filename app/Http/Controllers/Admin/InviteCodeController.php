<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReferralCode;
use App\Models\ReferralCodeUse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * E6 (admin79 re-audit): read-only invite-code oversight.
 *
 * Admin-only view over storage that already exists: referral_codes
 * (one code per user, active/revoked), users.signup_invite_code
 * (signups that arrived through a share link), and referral_code_uses
 * (a code bound to a brand as first referrer or position holder).
 * Amounts stay on the Ledger / Claims / Payouts pages — nothing here
 * computes or duplicates money. Link visits are not recorded anywhere
 * (the share link only writes the session), so no click counts are
 * shown. Identity hashes on code uses are never displayed.
 * Display only: no actions, no settings, no code generation.
 */
class InviteCodeController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $codes = ReferralCode::query()
            ->with('user')
            ->withCount('uses')
            ->addSelect(['signups_count' => User::query()
                ->selectRaw('count(*)')
                ->whereColumn('users.signup_invite_code', 'referral_codes.code')])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('code', 'like', "%{$q}%")
                        ->orWhereHas('user', fn ($u) => $u
                            ->where('name', 'like', "%{$q}%")
                            ->orWhere('email', 'like', "%{$q}%"));
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.invite-codes.index', [
            'codes' => $codes,
            'q' => $q,
            'counts' => [
                'codes' => ReferralCode::query()->count(),
                'active' => ReferralCode::query()->where('status', ReferralCode::STATUS_ACTIVE)->count(),
                'revoked' => ReferralCode::query()->where('status', ReferralCode::STATUS_REVOKED)->count(),
                'signups' => User::query()->whereNotNull('signup_invite_code')->count(),
                'bindings' => ReferralCodeUse::query()->count(),
            ],
            'recentUses' => ReferralCodeUse::query()
                ->with(['code', 'brandProfile'])
                ->latest('id')
                ->limit(20)
                ->get(),
            // Codes named at signup that no longer (or never did) exist
            // as issued codes — an abuse/typo signal, shown as a count.
            'unknownSignupCodes' => User::query()
                ->whereNotNull('signup_invite_code')
                ->whereNotIn('signup_invite_code', ReferralCode::query()->select('code'))
                ->count(),
        ]);
    }
}
