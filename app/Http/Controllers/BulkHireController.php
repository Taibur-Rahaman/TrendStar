<?php

namespace App\Http\Controllers;

use App\Domain\Hiring\BulkHireService;
use App\Models\Campaign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Bulk Hire: hire 5+ creators for one campaign in one step. */
class BulkHireController extends Controller
{
    public function store(Request $request, Campaign $campaign, BulkHireService $service): RedirectResponse
    {
        abort_unless($campaign->isOwnedBy(auth()->user()), 403);

        $data = $request->validate([
            'creator_user_ids' => ['required', 'array'],
            // exists: an unknown id would otherwise fail on the deal FK
            // mid-loop, after earlier deals were already created.
            'creator_user_ids.*' => ['integer', 'exists:users,id'],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'deliverables' => ['sometimes', 'array'],
            'deliverables.*' => ['string'],
        ]);

        try {
            $deals = $service->hire(
                $campaign,
                $data['creator_user_ids'],
                (int) $data['amount_minor'],
                $data['deliverables'] ?? [],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['creator_user_ids' => $e->getMessage()])->withInput();
        }

        return redirect()->route('dashboard')
            ->with('status', 'Hired '.count($deals).' creators. Each deal is now awaiting escrow.');
    }
}
