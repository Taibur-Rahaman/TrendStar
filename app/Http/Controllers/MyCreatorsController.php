<?php

namespace App\Http\Controllers;

use App\Domain\Hiring\TrustedPairService;
use App\Models\TrustedPair;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** "My Creators": the brand's creator pairs, trusted first, with 1-tap rebook. */
class MyCreatorsController extends Controller
{
    public function index(TrustedPairService $pairs): View
    {
        return view('brands.my-creators', [
            'pairs' => $pairs->forBrand(auth()->id())->load('creator.creatorProfile'),
        ]);
    }

    public function rebook(TrustedPair $pair, TrustedPairService $pairs): RedirectResponse
    {
        abort_unless($pair->brand_user_id === auth()->id(), 403);

        $deal = $pairs->rebook($pair);

        return redirect()->route('dashboard')
            ->with('status', "Rebooked {$deal->title} as {$deal->reference}. Awaiting escrow.");
    }
}
