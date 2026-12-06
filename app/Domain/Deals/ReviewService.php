<?php

namespace App\Domain\Deals;

use App\Models\Deal;
use App\Models\Review;
use App\Models\User;
use InvalidArgumentException;

/**
 * Blind reviews: neither side sees the other's review until both are in,
 * or the reveal deadline (config trendstar.review_reveal_days, 14) passes.
 */
final class ReviewService
{
    public function submit(Deal $deal, User $reviewer, int $rating, ?string $body = null): Review
    {
        if (! $deal->isReviewable()) {
            throw new InvalidArgumentException('Reviews open only on completed or paid-out deals.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Rating must be 1-5.');
        }
        $revieweeId = $reviewer->id === $deal->brand_user_id ? $deal->creator_user_id : $deal->brand_user_id;
        if (! $deal->isParty($reviewer)) {
            throw new InvalidArgumentException('Only a party to the deal can review it.');
        }
        if ($deal->reviews()->where('reviewer_id', $reviewer->id)->exists()) {
            throw new InvalidArgumentException('You have already reviewed this deal.');
        }

        $review = Review::create([
            'deal_id' => $deal->id,
            'reviewer_id' => $reviewer->id,
            'reviewee_id' => $revieweeId,
            'rating' => $rating,
            'body' => $body,
            'is_visible' => false,
        ]);

        // Both sides in: publish together.
        if ($deal->reviews()->count() >= 2) {
            $deal->reviews()->update(['is_visible' => true]);
        }

        return $review->fresh();
    }

    /** Reveal single reviews whose deadline has passed. Returns count revealed. */
    public function revealDue(): int
    {
        $deadline = now()->subDays((int) config('trendstar.review_reveal_days', 14));

        return Review::query()->where('is_visible', false)->whereNull('removed_at')
            ->where('created_at', '<=', $deadline)->update(['is_visible' => true]);
    }

    public function remove(Review $review, ?string $reason = null): Review
    {
        $review->forceFill(['removed_at' => now(), 'removed_reason' => $reason, 'is_visible' => false])->save();

        return $review->fresh();
    }
}
