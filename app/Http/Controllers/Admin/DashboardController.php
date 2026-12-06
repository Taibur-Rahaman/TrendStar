<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BioVerification;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\CrmIssue;
use App\Models\Dispute;
use App\Models\PayoutMethod;
use App\Models\User;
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
        ]);
    }
}
