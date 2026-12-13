<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded subscription charge attempt. Status is "succeeded" or
 * "failed"; a failed subscribe attempt has subscription_id null (no
 * subscription was created) with the plan and failure reason in meta.
 * Gateway "stub" rows are placeholders: live=false, reference "stub-…",
 * no money moved.
 */
class SubscriptionPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'live' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
