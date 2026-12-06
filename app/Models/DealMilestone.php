<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * DealMilestone — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's title/sort_order into Lane B's
 * label/sequence/trigger (milestone 1 = draft approval, 2 = post).
 */
class DealMilestone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'hold_release_at' => 'datetime',
            'paid_out_at' => 'datetime',
            'released_at' => 'datetime',
            'sequence' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DealMilestone $milestone) {
            if (empty($milestone->sequence) && ! empty($milestone->sort_order)) {
                $milestone->sequence = (int) $milestone->sort_order;
            }
            if (empty($milestone->sort_order) && ! empty($milestone->sequence)) {
                $milestone->sort_order = (int) $milestone->sequence;
            }
            if (empty($milestone->label) && ! empty($milestone->title)) {
                $milestone->label = $milestone->title;
            }
            if (empty($milestone->title) && ! empty($milestone->label)) {
                $milestone->title = $milestone->label;
            }
            if (empty($milestone->trigger)) {
                $milestone->trigger = ((int) ($milestone->sequence ?? 1) === 1) ? 'draft_approved' : 'posted';
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function escrowHold(): HasOne
    {
        return $this->hasOne(EscrowHold::class, 'deal_milestone_id');
    }

    public function escrowHolds(): HasMany
    {
        return $this->hasMany(EscrowHold::class);
    }

    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class, 'deal_milestone_id');
    }

    public function isReleased(): bool
    {
        return in_array($this->status, ['released', 'paid_out'], true);
    }
}
