<?php

namespace App\Http\Controllers;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\Deal;
use App\Models\EscrowHold;
use App\Models\Payout;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard (SteadFast-inspired redesign): greeting, stat cards,
 * quick-action tiles and a wallet card, all from real data. The stat
 * figures count live records only — no invented numbers.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Brief 8c light view: joined through an invite link, no profile
        // and no deal yet, so only the invite area is open.
        if ($user->isInviteLight()) {
            return redirect()->route('invite.index');
        }

        $isBrand = ($user->active_mode ?? Mode::Creator) === Mode::Brand;

        return view('dashboard', [
            'user' => $user,
            'mode' => $user->active_mode ?? Mode::Creator,
            'myCampaigns' => $user->campaigns()->latest()->take(5)->get(),
            'myApplications' => $user->applications()->with('campaign')->latest()->take(5)->get(),
            // Brief 6: profile status for the dashboard profile card.
            'creatorProfile' => $user->creatorProfile()->first(),
            'brandProfile' => $user->brandProfile()->first(),
            'myDeals' => $user->dealsAsBrand()->orWhere('creator_user_id', $user->id)
                ->latest()->take(5)->get(),
            // Dashboard UI redesign: real wallet totals (same queries as
            // WalletController) and the stat-card figures.
            'walletTotals' => $this->walletTotals($user->id),
            'rightNow' => $isBrand ? $this->brandRightNow($user->id) : $this->creatorRightNow($user->id),
        ]);
    }

    /** @return array{in_hold:int,ready:int,paid:int,escrow_held:int} */
    private function walletTotals(int $userId): array
    {
        $user = User::findOrFail($userId);

        return array_merge($user->walletBalanceSummary(), [
            'paid' => (int) Payout::where('user_id', $userId)->where('status', 'paid')->sum('amount_minor'),
        ]);
    }

    /**
     * Creator stat cards: applications awaiting a brand reply, deals in
     * progress, drafts still to send, and money sitting in the payout hold.
     * Each entry is [icon, tint, label, sub, value, href]; the blade
     * renders the label + value as a stat card.
     */
    private function creatorRightNow(int $userId): array
    {
        return [
            [
                'icon' => 'clock',
                'tint' => 'amber',
                'label' => 'Applications waiting',
                'sub' => 'Brands have not replied yet',
                'value' => (string) CampaignApplication::where('user_id', $userId)->where('status', 'pending')->count(),
                'href' => route('dashboard').'#my-applications',
            ],
            [
                'icon' => 'briefcase',
                'tint' => 'blue',
                'label' => 'Deals in progress',
                'sub' => 'Funded or draft submitted',
                'value' => (string) Deal::where('creator_user_id', $userId)->whereIn('status', ['funded', 'draft_submitted'])->count(),
                'href' => route('dashboard').'#my-deals',
            ],
            [
                'icon' => 'film',
                'tint' => 'orange',
                'label' => 'Drafts to send',
                'sub' => 'Funded deals waiting on your draft',
                'value' => (string) Deal::where('creator_user_id', $userId)->where('status', 'funded')->count(),
                'href' => route('dashboard').'#my-deals',
            ],
            [
                'icon' => 'wallet',
                'tint' => 'green',
                'label' => 'Payout in hold',
                'sub' => 'Released after the 7-day hold',
                'value' => Money::format((int) Payout::where('user_id', $userId)->where('status', 'held')->sum('amount_minor')),
                'href' => route('wallet.index'),
            ],
        ];
    }

    /**
     * Brand stat cards: live campaigns, applications to review, deals
     * waiting on a creator draft, and money held in escrow. Each entry is
     * [icon, tint, label, sub, value, href]; the blade renders the label
     * + value as a stat card.
     */
    private function brandRightNow(int $userId): array
    {
        return [
            [
                'icon' => 'megaphone',
                'tint' => 'orange',
                'label' => 'Live campaigns',
                'sub' => 'Open for applications',
                'value' => (string) Campaign::where('user_id', $userId)->where('status', 'open')->count(),
                'href' => route('dashboard').'#my-campaigns',
            ],
            [
                'icon' => 'users',
                'tint' => 'blue',
                'label' => 'Applications to review',
                'sub' => 'Waiting on your shortlist',
                'value' => (string) CampaignApplication::whereHas('campaign', fn ($q) => $q->where('user_id', $userId))->where('status', 'pending')->count(),
                'href' => route('dashboard').'#my-campaigns',
            ],
            [
                'icon' => 'film',
                'tint' => 'amber',
                'label' => 'Deals awaiting draft',
                'sub' => 'Funded, creator has not sent a draft',
                'value' => (string) Deal::where('brand_user_id', $userId)->where('status', 'funded')->count(),
                'href' => route('dashboard').'#my-deals',
            ],
            [
                'icon' => 'wallet',
                'tint' => 'green',
                'label' => 'In escrow',
                'sub' => 'Funds held on your deals',
                'value' => Money::format((int) EscrowHold::whereHas('deal', fn ($q) => $q->where('brand_user_id', $userId))->whereIn('status', ['held', 'in_payout_hold', 'disputed'])->sum('amount_minor')),
                'href' => route('wallet.index'),
            ],
        ];
    }
}
