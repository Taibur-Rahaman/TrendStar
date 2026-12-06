<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Deals\ReviewService;
use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** Remove a fake review. The row is kept, flagged, and hidden — never hard-deleted. */
    public function remove(Request $request, Review $review, ReviewService $reviews): RedirectResponse
    {
        $reviews->remove($review, $request->input('reason'));

        return redirect()->route('admin.dashboard')->with('status', 'Review removed.');
    }
}
