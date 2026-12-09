<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Payout — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() fills Lane B's required uuid. payout_method_id is
 * nullable (Lane B migration relaxed at merge: Lane C creates queued
 * payouts before any method exists; DealPayoutController attaches it).
 */
class Payout extends Model
{
    /** L2: explicit allow-list (see Deal::$fillable for the reasoning). */
    protected $fillable = [
        'deal_id',
        'deal_milestone_id',
        'user_id',
        'amount_minor',
        'currency',
        'status',
        'hold_release_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'hold_release_at' => 'datetime',
            'released_at' => 'datetime',
            'paid_out_at' => 'datetime',
            'bio_recheck_passed_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Payout $payout) {
            if (empty($payout->uuid)) {
                $payout->uuid = (string) Str::uuid();
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(DealMilestone::class, 'deal_milestone_id');
    }

    public function dealCreator(): BelongsTo
    {
        return $this->belongsTo(DealCreator::class, 'deal_creator_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PayoutMethod::class, 'payout_method_id');
    }

    public function payoutMethod(): BelongsTo
    {
        return $this->belongsTo(PayoutMethod::class, 'payout_method_id');
    }

    public function isReleasable(): bool
    {
        return $this->status === 'ready';
    }

    /** Days left on the hold, rounded up (6d 23h shows as 7 days left). */
    public function holdDaysRemaining(): int
    {
        if ($this->hold_release_at === null) {
            return 0;
        }
        $seconds = now()->diffInSeconds($this->hold_release_at, false);

        return $seconds <= 0 ? 0 : (int) ceil($seconds / 86400);
    }
}
