<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Review — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's reviewer_id/reviewee_id into Lane B's
 * reviewer_user_id/reviewee_user_id and derives reviewer_role from the
 * deal (brand side vs creator side).
 */
class Review extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_removed_by_admin' => 'boolean',
            'is_visible' => 'boolean',
            'rating' => 'integer',
            'visible_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Review $review) {
            if (empty($review->reviewer_user_id) && ! empty($review->reviewer_id)) {
                $review->reviewer_user_id = $review->reviewer_id;
            }
            if (empty($review->reviewer_id) && ! empty($review->reviewer_user_id)) {
                $review->reviewer_id = $review->reviewer_user_id;
            }
            if (empty($review->reviewee_user_id) && ! empty($review->reviewee_id)) {
                $review->reviewee_user_id = $review->reviewee_id;
            }
            if (empty($review->reviewee_id) && ! empty($review->reviewee_user_id)) {
                $review->reviewee_id = $review->reviewee_user_id;
            }
            if (empty($review->reviewer_role) && ! empty($review->reviewer_id) && ! empty($review->deal_id)) {
                $deal = Deal::query()->find($review->deal_id);
                if ($deal !== null) {
                    $review->reviewer_role = ((int) $deal->brand_user_id === (int) $review->reviewer_id) ? 'brand' : 'creator';
                }
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviewerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function reviewee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_id');
    }

    public function revieweeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_user_id');
    }

    public function removedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'removed_by_admin_id');
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'removed_by_admin_id');
    }
}
