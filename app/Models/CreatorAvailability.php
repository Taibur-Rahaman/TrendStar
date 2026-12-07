<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CreatorAvailability — TrendStar Lane B schema model (table `creator_availability`).
 */
class CreatorAvailability extends Model
{
    /** The Lane B migration names the table in the singular. */
    protected $table = 'creator_availability';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }
}
