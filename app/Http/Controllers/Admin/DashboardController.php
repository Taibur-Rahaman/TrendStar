<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\BioVerification;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\CrmIssue;
use App\Models\Dispute;
use App\Models\PayoutMethod;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'Users' => User::count(),
                'Creator profiles' => CreatorProfile::count(),
                'Open campaigns' => Campaign::open()->count(),
            ],
            // Lane D queue counts.
            'queue' => [
                'Pending bio checks' => BioVerification::where('status', 'pending')->count(),
                'Open CRM issues' => CrmIssue::whereIn('status', ['open', 'in_progress', 'waiting'])->count(),
                'Open disputes' => Dispute::whereIn('status', ['open', 'investigating'])->count(),
                'Unverified payout methods' => PayoutMethod::where('is_verified', false)->count(),
            ],
            'rules' => [
                'Brand fee' => config('trendstar.brand_fee_percent').'%',
                'Creator commission' => config('trendstar.creator_commission_percent').'% of deal',
                'Monthly cashback' => config('trendstar.monthly_cashback_percent').'% from deal '.config('trendstar.cashback_from_deal_number'),
                'Payout hold' => config('trendstar.payout_hold_days').' days',
                'Draft review window' => config('trendstar.draft_review_hours').'h, auto-approve '.config('trendstar.draft_auto_approve_hours').'h',
            ],
            // WS-4: system notices — unread database notifications for this
            // admin (ops health alerts + daily digest). Same notifications
            // table / database channel the marketplace bell already uses.
            'notices' => auth('admin')->user()->unreadNotifications()->latest()->limit(10)->get(),
        ]);
    }

    /** Mark all of this admin's unread system notices read. */
    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $admin = $request->user('admin');
        $count = $admin->unreadNotifications()->update(['read_at' => now()]);

        // Acknowledging ops notices is an admin write like any other:
        // record who cleared them and how many. A no-op click (nothing
        // unread, nothing written) writes no audit row, matching the
        // no-change paths in campaign / platform-settings updates.
        if ($count > 0) {
            AdminAudit::log($admin, 'admin.notifications_read', Admin::class, $admin->id, ['count' => $count], $request->ip());
        }

        return redirect()->route('admin.dashboard');
    }
}
