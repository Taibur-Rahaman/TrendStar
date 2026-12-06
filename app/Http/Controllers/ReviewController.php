<?php

namespace App\Http\Controllers;

use App\Domain\Deals\ReviewService;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, Deal $deal, ReviewService $reviews): RedirectResponse
    {
        if ($deal->reviews()->where('reviewer_id', $request->user()->id)->exists()) {
            abort(422, 'You have already reviewed this deal.');
        }

        try {
            $reviews->submit($deal, $request->user(), (int) $request->validated('rating'), $request->validated('body'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['rating' => $e->getMessage()]);
        }

        return redirect()->route('deals.show', $deal)->with('status', 'Review submitted. Blind reviews publish together when both sides have reviewed.');
    }
}
