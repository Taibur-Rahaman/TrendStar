<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BioVerification;
use App\Notifications\BioRecheckDue;
use App\Services\Admin\AdminAudit;
use App\Services\BioCode\BioVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BioVerificationController extends Controller
{
    public function index(Request $request): View
    {
        $records = BioVerification::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('platform'), fn ($q) => $q->where('platform', $request->input('platform')))
            ->with('creatorProfile.user')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.bio.index', [
            'records' => $records,
            'statuses' => ['pending', 'verified', 'failed', 'expired', 'revoked'],
            'platforms' => BioVerification::PLATFORMS,
        ]);
    }

    public function show(BioVerification $bioVerification): View
    {
        return view('admin.bio.index', [
            'records' => BioVerification::with('creatorProfile.user')->latest()->paginate(20),
            'statuses' => ['pending', 'verified', 'failed', 'expired', 'revoked'],
            'platforms' => BioVerification::PLATFORMS,
            'selected' => $bioVerification->load('creatorProfile.user', 'checkedByAdmin'),
        ]);
    }

    public function verify(Request $request, BioVerification $bioVerification, BioVerificationService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $service->verifyManually($bioVerification, $admin, $data['note'] ?? null);
        AdminAudit::log($admin, 'bio.verify', BioVerification::class, $bioVerification->id, ['status' => ['pending', 'verified']], $request->ip());

        return redirect()->route('admin.bio.index')->with('status', 'Handle verified by bio code.');
    }

    public function reject(Request $request, BioVerification $bioVerification, BioVerificationService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $service->reject($bioVerification, $admin, $data['reason']);
        AdminAudit::log($admin, 'bio.reject', BioVerification::class, $bioVerification->id, ['reason' => $data['reason']], $request->ip());

        return redirect()->route('admin.bio.index')->with('status', 'Verification rejected with a reason.');
    }

    /** Expire stale codes and queue re-check notifications for due badges. */
    public function recheck(Request $request, BioVerificationService $service): RedirectResponse
    {
        $expired = $service->expireStale();
        $due = $service->dueForRecheck();
        $notified = 0;

        foreach ($due as $record) {
            $user = $record->creatorProfile?->user;
            if ($user) {
                $user->notify(new BioRecheckDue($record));
                $notified++;
            }
        }

        AdminAudit::log($request->user('admin'), 'bio.recheck_run', null, null, [
            'expired' => $expired,
            'notified' => $notified,
        ], $request->ip());

        return redirect()->route('admin.bio.index')->with('status', "Re-check run: {$expired} code(s) expired, {$notified} creator(s) notified.");
    }
}
