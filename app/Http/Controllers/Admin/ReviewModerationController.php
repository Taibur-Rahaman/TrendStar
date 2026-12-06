<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreatorProfile;
use App\Models\Review;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReviewModerationController extends Controller
{
    public function index(): View
    {
        return view('admin.reviews.index', [
            'reviews' => Review::with(['deal', 'reviewer', 'reviewee'])->latest()->paginate(20),
        ]);
    }

    /** Remove a review flagged as fake: soft-remove + audit + reason, then recalculate the profile rating. */
    public function destroy(Review $review): RedirectResponse
    {
        $admin = auth('admin')->user();

        $review->forceFill([
            'is_removed_by_admin' => true,
            'is_visible' => false,
            'removed_by_admin_id' => $admin->id,
        ])->save();

        AdminAudit::log($admin, 'review.remove', Review::class, $review->id, [
            'reason' => 'Flagged as fake',
        ], request()->ip());

        $this->recalculateRating($review->reviewee_user_id);

        return redirect()->route('admin.reviews.index')->with('status', 'Review removed and the profile rating was recalculated.');
    }

    private function recalculateRating(int $revieweeUserId): void
    {
        $profile = CreatorProfile::where('user_id', $revieweeUserId)->first();
        if (! $profile) {
            return;
        }

        $average = Review::where('reviewee_user_id', $revieweeUserId)
            ->where('is_removed_by_admin', false)
            ->where('is_visible', true)
            ->avg('rating');

        $profile->forceFill(['rating' => $average ? round((float) $average, 1) : 0])->save();
    }
}
