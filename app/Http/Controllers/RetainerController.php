<?php

namespace App\Http\Controllers;

use App\Domain\Retainers\RetainerService;
use App\Models\Retainer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Ambassador Retainer: create a monthly contract, bill a month. */
class RetainerController extends Controller
{
    public function store(Request $request, RetainerService $service): RedirectResponse
    {
        $data = $request->validate([
            'creator_user_id' => ['required', 'integer'],
            'category' => ['required', 'string', 'max:40'],
            'duration_months' => ['required', 'integer'],
            'monthly_amount_minor' => ['required', 'integer', 'min:0'],
            'deliverables' => ['sometimes', 'array'],
            'deliverables.*' => ['string'],
            'is_exclusive' => ['sometimes', 'boolean'],
        ]);

        $retainer = $service->create(
            auth()->id(),
            (int) $data['creator_user_id'],
            $data['category'],
            (int) $data['duration_months'],
            (int) $data['monthly_amount_minor'],
            $data['deliverables'] ?? null,
            (bool) ($data['is_exclusive'] ?? true),
        );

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
