<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Verification\PayoutIdentityCheck;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\EscrowHold;
use App\Models\PayoutMethod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CampaignMonitorController extends Controller
{
    /** Read-only monitor: admin never edits deal amounts from here. */
    public function index(Request $request): View
    {
        $deals = Deal::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('brand_user_id'), fn ($q) => $q->where('brand_user_id', $request->integer('brand_user_id')))
            ->when($request->filled('creator_user_id'), fn ($q) => $q->where('creator_user_id', $request->integer('creator_user_id')))
            ->with(['brand', 'creator', 'campaign'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.monitor.index', [
            'deals' => $deals,
            'campaigns' => Campaign::with('owner')->latest()->paginate(20, ['*'], 'campaign_page'),
            'statuses' => ['awaiting_escrow', 'funded', 'draft_submitted', 'in_hold', 'released', 'refunded', 'cancelled'],
        ]);
    }

    public function show(Deal $deal): View
    {
        $deal->load(['brand', 'creator', 'campaign']);

        $brandPhone = User::where('id', $deal->brand_user_id)->value('phone');
        $creatorPhone = User::where('id', $deal->creator_user_id)->value('phone');
        $brandPayout = PayoutMethod::where('user_id', $deal->brand_user_id)->orderByDesc('id')->value('account_ref_hash');
        $creatorPayout = PayoutMethod::where('user_id', $deal->creator_user_id)->orderByDesc('id')->value('account_ref_hash');

        return view('admin.monitor.index', [
            'deals' => Deal::where('id', $deal->id)->with(['brand', 'creator', 'campaign'])->paginate(20),
            'campaigns' => Campaign::with('owner')->latest()->paginate(20, ['*'], 'campaign_page'),
            'statuses' => ['awaiting_escrow', 'funded', 'draft_submitted', 'in_hold', 'released', 'refunded', 'cancelled'],
            'selectedDeal' => $deal,
            'holds' => EscrowHold::where('deal_id', $deal->id)->latest()->get(),
            'disputes' => $deal->id ? Dispute::where('deal_id', $deal->id)->latest()->get() : collect(),
            'identityFlag' => PayoutIdentityCheck::blocked($brandPhone, $creatorPhone, $brandPayout, $creatorPayout),
            'identityReason' => PayoutIdentityCheck::reason($brandPhone, $creatorPhone, $brandPayout, $creatorPayout),
        ]);
    }
}
