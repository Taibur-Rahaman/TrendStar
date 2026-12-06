<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ladder-level change for a creator. Laravel would pluralise this
 * model to `creator_ladder_histories`, so the table name is explicit.
 *
 * MERGED (Lane J base + Lane B extras): Lane J's explicit table plus Lane
 * B's `changed_at` cast.
 */
class CreatorLadderHistory extends Model
{
    protected $table = 'creator_ladder_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }
}
