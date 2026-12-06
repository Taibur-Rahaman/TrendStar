<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BioVerification;
use App\Models\PayoutMethod;
use App\Models\PhoneVerification;
use App\Services\Admin\AdminAudit;
use App\Services\BioCode\BioVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VerificationQueueController extends Controller
{
    public function index(): View
    {
        return view('admin.verification.index', [
            'bio' => BioVerification::where('status', 'pending')->with('creatorProfile.user')->latest()->paginate(20, ['*'], 'bio_page'),
            'phones' => PhoneVerification::where('status', '!=', 'verified')->with('user')->latest()->paginate(20, ['*'], 'phone_page'),
            'payouts' => PayoutMethod::where('is_verified', false)->with('user')->latest()->paginate(20, ['*'], 'payout_page'),
            'counts' => [
                'Pending bio checks' => BioVerification::where('status', 'pending')->count(),
                'Unverified phones' => PhoneVerification::where('status', '!=', 'verified')->count(),
                'Unverified payout methods' => PayoutMethod::where('is_verified', false)->count(),
            ],
        ]);
    }

    public function show(BioVerification $bioVerification): View
    {
        return view('admin.verification.index', [
            'bio' => BioVerification::where('status', 'pending')->with('creatorProfile.user')->latest()->paginate(20, ['*'], 'bio_page'),
            'phones' => PhoneVerification::where('status', '!=', 'verified')->with('user')->latest()->paginate(20, ['*'], 'phone_page'),
            'payouts' => PayoutMethod::where('is_verified', false)->with('user')->latest()->paginate(20, ['*'], 'payout_page'),
            'counts' => [
                'Pending bio checks' => BioVerification::where('status', 'pending')->count(),
                'Unverified phones' => PhoneVerification::where('status', '!=', 'verified')->count(),
                'Unverified payout methods' => PayoutMethod::where('is_verified', false)->count(),
            ],
            'selectedBio' => $bioVerification->load('creatorProfile.user'),
        ]);
    }

    /** Approve one queued item: bio, phone or payout method. */
    public function approve(Request $request, BioVerificationService $bio): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate([
            'type' => ['required', 'in:bio,phone,payout'],
            'id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['type'] === 'bio') {
            $this->approveBio($bio, (int) $data['id'], $admin, $data['note'] ?? null);
        } elseif ($data['type'] === 'phone') {
            $this->approvePhone((int) $data['id'], $admin);
        } else {
            $this->approvePayout((int) $data['id'], $admin);
        }

        return redirect()->route('admin.verification.index')->with('status', 'Verification approved.');
    }

    /** Reject one queued item. A reason is always required. */
    public function reject(Request $request, BioVerificationService $bio): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate([
            'type' => ['required', 'in:bio,phone,payout'],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($data['type'] === 'bio') {
            $bio->reject(BioVerification::findOrFail((int) $data['id']), $admin, $data['reason']);
        } elseif ($data['type'] === 'phone') {
            PhoneVerification::findOrFail((int) $data['id'])->forceFill(['status' => 'failed'])->save();
        } else {
            PayoutMethod::findOrFail((int) $data['id'])->forceFill(['is_verified' => false])->save();
        }

        AdminAudit::log($admin, 'verification.reject', $data['type'], (int) $data['id'], ['reason' => $data['reason']], $request->ip());

        return redirect()->route('admin.verification.index')->with('status', 'Verification rejected with a reason.');
    }

    private function approveBio(BioVerificationService $bio, int $id, $admin, ?string $note): void
    {
        $record = BioVerification::findOrFail($id);
        $bio->verifyManually($record, $admin, $note);
        AdminAudit::log($admin, 'verification.approve', BioVerification::class, $id, ['status' => ['pending', 'verified']]);
    }

    private function approvePhone(int $id, $admin): void
    {
        $row = PhoneVerification::findOrFail($id);
        $row->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
        AdminAudit::log($admin, 'verification.approve', PhoneVerification::class, $id, ['status' => ['sent', 'verified']]);
    }

    private function approvePayout(int $id, $admin): void
    {
        $row = PayoutMethod::findOrFail($id);
        $row->forceFill(['is_verified' => true, 'verified_at' => now()])->save();
        AdminAudit::log($admin, 'verification.approve', PayoutMethod::class, $id, ['is_verified' => [false, true]]);
    }
}
