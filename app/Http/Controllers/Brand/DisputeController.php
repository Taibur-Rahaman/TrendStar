<?php

namespace App\Http\Controllers\Brand;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Dispute;
use App\Services\Disputes\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $dealIds = Deal::where('brand_user_id', $request->user()->id)->pluck('id');

        return view('brand.disputes.index', [
            'disputes' => Dispute::whereIn('deal_id', $dealIds)->with('deal')->latest()->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        return view('brand.disputes.create', [
            'deals' => Deal::where('brand_user_id', $request->user()->id)->latest()->get(),
            'reasons' => Dispute::REASONS,
        ]);
    }

    public function store(Request $request, DisputeService $service): RedirectResponse
    {
        $data = $request->validate([
            'deal_id' => ['required', 'exists:deals,id'],
            'reason' => ['required', 'in:'.implode(',', Dispute::REASONS)],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        $deal = Deal::findOrFail($data['deal_id']);
        $this->authorize('create', [Dispute::class, $deal]);

        try {
            $dispute = $service->open($deal, $request->user(), $data['reason'], $data['description']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['deal_id' => $e->getMessage()])->withInput();
        }

        return redirect()->route('brand.disputes.show', $dispute)->with('status', 'Your dispute was opened. An admin will review it.');
    }

    public function show(Dispute $dispute): View
    {
        $this->authorize('view', $dispute);

        return view('brand.disputes.show', [
            'dispute' => $dispute->load('deal'),
        ]);
    }
}
