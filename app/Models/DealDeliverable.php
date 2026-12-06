<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One deliverable inside a deal (e.g. "1 Reel", "3 Stories"). A
 * deliverable in `revision_requested` blocks the 48h auto-approve.
 *
 * MERGED (Lane J base + Lane B/C extras): Lane J's revision check plus the
 * merged B/C casts and the type↔deliverable_type saving() bridge.
 */
class DealDeliverable extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'auto_approve_at' => 'datetime',
            'draft_round' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'review_due_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DealDeliverable $deliverable) {
            if (empty($deliverable->deliverable_type) && ! empty($deliverable->type)) {
                $deliverable->deliverable_type = $deliverable->type;
            }
            if (empty($deliverable->type) && ! empty($deliverable->deliverable_type)) {
                $deliverable->type = $deliverable->deliverable_type;
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function isRevisionRequested(): bool
    {
        return $this->status === 'revision_requested';
    }
}
