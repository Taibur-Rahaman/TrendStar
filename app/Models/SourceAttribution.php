<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SourceAttribution — merged Lane B schema model + Lane G behaviour.
 * One "Where did you hear?" answer per user + context (+ pair for
 * first chat). Answers are stored once and never shown back; friend
 * phone numbers are stored hashed only.
 */
class SourceAttribution extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'answered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function referralClaims(): HasMany
    {
        return $this->hasMany(ReferralClaim::class);
    }
}
