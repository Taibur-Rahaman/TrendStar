<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChallengePrize extends Model
{
    /** L2: explicit allow-list (see Deal::$fillable for the reasoning). */
    protected $fillable = [
        'challenge_pool_id',
        'challenge_entry_id',
        'creator_user_id',
        'deal_id',
        'kind',
        'rank',
        'gross_minor',
        'currency',
    ];

    public function pool(): BelongsTo
    {
        return $this->belongsTo(ChallengePool::class, 'challenge_pool_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ChallengeEntry::class, 'challenge_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }
}
