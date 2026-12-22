<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\DealDeliverable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Deal deliverables: add one, or ask for a revision (blocks auto-approve). */
class DealDeliverableController extends Controller
{
    public function store(Request $request, Deal $deal): RedirectResponse
    {
        abort_unless($deal->brand_user_id === auth()->id() || $deal->creator_user_id === auth()->id(), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $deal->deliverables()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'pending',
        ]);

        return redirect()->route('dashboard')->with('status', 'Deliverable added.');
    }

    public function requestRevision(Request $request, Deal $deal, DealDeliverable $deliverable): RedirectResponse
    {
        abort_unless($deal->brand_user_id === auth()->id(), 403);
        abort_unless($deliverable->deal_id === $deal->id, 404);
        // Only a submitted draft can be sent back: flipping a pending,
        // approved or posted deliverable would corrupt the revision count
        // (round 3+ carries a fee) and bypass the draft-review flow.
        abort_unless($deliverable->status === 'draft_submitted', 422, 'Only a submitted draft can be sent back for revision.');

        $deliverable->forceFill(['status' => 'revision_requested'])->save();

        return redirect()->route('dashboard')
            ->with('status', 'Revision requested. Auto-approve is paused for this deal.');
    }
}
