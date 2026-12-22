<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Services\Admin\AdminAudit;
use App\Services\Disputes\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $disputes = Dispute::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['deal.brand', 'deal.creator'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.disputes.index', [
            'disputes' => $disputes,
            'statuses' => ['open', 'investigating', 'resolved_refund', 'resolved_release', 'resolved_replacement', 'closed'],
        ]);
    }

    public function show(Dispute $dispute): View
    {
        $dispute->load(['deal.brand', 'deal.creator', 'raisedBy', 'resolvedBy']);

        return view('admin.disputes.show', [
            'dispute' => $dispute,
            'guaranteeCovered' => (new DisputeService)->isGuaranteeCovered($dispute->deal),
        ]);
    }

    public function update(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate([
            'outcome' => ['required', 'in:resolved_refund,resolved_release,resolved_replacement,closed,investigating'],
            'resolution' => ['nullable', 'string', 'max:5000'],
            'refund_amount_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        // Moving to investigating is a status step, not a resolution.
        // A resolved/closed dispute must stay decided: moving it back to
        // investigating would resurrect it for a second resolution.
        if ($data['outcome'] === 'investigating') {
            if (! in_array($dispute->status, ['open', 'investigating'], true)) {
                return back()->withErrors(['outcome' => 'This dispute is already decided.']);
            }
            $dispute->forceFill(['status' => 'investigating'])->save();
            AdminAudit::log($admin, 'dispute.investigating', Dispute::class, $dispute->id, null, $request->ip());

            return redirect()->route('admin.disputes.show', $dispute)->with('status', 'Dispute is now under investigation.');
        }

        try {
            $service->resolve($dispute, $admin, $data['outcome'], $data['resolution'] ?? null, $data['refund_amount_minor'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['outcome' => $e->getMessage()]);
        }

        AdminAudit::log($admin, 'dispute.resolve', Dispute::class, $dispute->id, ['outcome' => $data['outcome']], $request->ip());

        return redirect()->route('admin.disputes.show', $dispute)->with('status', 'Dispute resolved.');
    }

    public function note(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        $admin = auth('admin')->user();
        $data = $request->validate(['admin_note' => ['required', 'string', 'max:5000']]);

        $service->addNote($dispute, $admin, $data['admin_note']);
        AdminAudit::log($admin, 'dispute.note', Dispute::class, $dispute->id, null, $request->ip());

        return redirect()->route('admin.disputes.show', $dispute)->with('status', 'Note added.');
    }
}
