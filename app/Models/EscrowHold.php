<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EscrowHold — merged Lane B schema model + Lane C behaviour.
 * MERGE: Lane C's `release_at` and Lane B's `hold_release_at` coexist;
 * EscrowService reads release_at, the payout flow reads hold_release_at.
 */
class EscrowHold extends Model
{
    /** L2: explicit allow-list (see Deal::$fillable for the reasoning). */
    protected $fillable = [
        'deal_id',
        'deal_milestone_id',
        'amount_minor',
        'currency',
        'status',
        'approved_at',
        'hold_release_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'approved_at' => 'datetime',
            'held_at' => 'datetime',
            'hold_release_at' => 'datetime',
            'release_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(DealMilestone::class, 'deal_milestone_id');
    }

    public function dealMilestone(): BelongsTo
    {
        return $this->belongsTo(DealMilestone::class, 'deal_milestone_id');
    }

    public function isInHold(): bool
    {
        return in_array($this->status, ['held', 'in_payout_hold'], true);
    }
}
