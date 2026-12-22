<?php

namespace App\Http\Controllers;

use App\Domain\Retainers\RetainerService;
use App\Models\Retainer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Ambassador Retainer: create a monthly contract, bill a month. */
class RetainerController extends Controller
{
    public function store(Request $request, RetainerService $service): RedirectResponse
    {
        $data = $request->validate([
            // exists (as in GiftingController): an unknown id would
            // otherwise fail on the retainer FK as a 500.
            'creator_user_id' => ['required', 'integer', 'exists:users,id'],
            'category' => ['required', 'string', 'max:40'],
            'duration_months' => ['required', 'integer'],
            'monthly_amount_minor' => ['required', 'integer', 'min:0'],
            'deliverables' => ['sometimes', 'array'],
            'deliverables.*' => ['string'],
            'is_exclusive' => ['sometimes', 'boolean'],
        ]);

        try {
            $retainer = $service->create(
                auth()->id(),
                (int) $data['creator_user_id'],
                $data['category'],
                (int) $data['duration_months'],
                (int) $data['monthly_amount_minor'],
                $data['deliverables'] ?? null,
                (bool) ($data['is_exclusive'] ?? true),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['creator_user_id' => $e->getMessage()])->withInput();
        }

        return redirect()->route('dashboard')
            ->with('status', "Retainer created for {$retainer->duration_months} months at {$retainer->monthly_amount_minor} per month.");
    }

    public function bill(Request $request, Retainer $retainer, RetainerService $service): RedirectResponse
    {
        abort_unless($retainer->brand_user_id === auth()->id(), 403);

        $billing = $service->billMonth($retainer);

        return redirect()->route('dashboard')
            ->with('status', "Billed {$billing->amount_minor} for {$billing->period_start->format('Y-m')}. Deal {$billing->deal->reference} is awaiting escrow.");
    }
}
