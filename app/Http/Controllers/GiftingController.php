<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\GiftingService;
use App\Models\GiftShipment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GiftingController extends Controller
{
    public function __construct(private readonly GiftingService $gifting = new GiftingService) {}

    public function index(Request $request): View
    {
        $shipments = GiftShipment::query()
            ->with(['brand', 'creator'])
            ->latest()
            ->paginate(20);

        return view('gifts.index', ['shipments' => $shipments]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'creator_user_id' => ['required', 'integer', 'exists:users,id'],
            'product_name' => ['required', 'string', 'max:255'],
            'product_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $creator = User::findOrFail($data['creator_user_id']);
        $this->gifting->seed(
            $request->user(), $creator, $data['product_name'],
            isset($data['product_value']) ? $data['product_value'] * 100 : null,
        );

        return back()->with('status', 'Product seeded. No cash, no deal, no escrow — product only.');
    }

    public function transition(Request $request, GiftShipment $shipment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:shipped,received,posted,no_post,lost'],
            'post_url' => ['nullable', 'url', 'max:500'],
        ]);

        $this->gifting->transition($shipment, $data['status'], $data['post_url'] ?? null);

        return back()->with('status', "Shipment moved to {$data['status']}. Seeder score updated.");
    }
}
