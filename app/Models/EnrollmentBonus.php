<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EnrollmentBonus — merged Lane B schema model + Lane G behaviour.
 * MERGE: Lane G's status constants + referrer()/triggeredDeal()/isPayable()
 * added; Lane B's firstReferrer() kept. saving() mirrors Lane G's
 * referrer_user_id into Lane B's required first_referrer_id and back.
 * WS-6: the enrolment bonus is folded into the first deal's 10%
 * first-referrer share, so amount stays exactly 0 (hard-locked config)
 * and a recorded row is never separately payable; see isPayable().
 */
class EnrollmentBonus extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAYABLE = 'payable';

    public const STATUS_PAID = 'paid';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (EnrollmentBonus $bonus) {
            if (empty($bonus->first_referrer_id) && ! empty($bonus->referrer_user_id)) {
                $bonus->first_referrer_id = $bonus->referrer_user_id;
            }
            if (empty($bonus->referrer_user_id) && ! empty($bonus->first_referrer_id)) {
                $bonus->referrer_user_id = $bonus->first_referrer_id;
            }
        });
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function firstReferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_referrer_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function triggeredDeal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'triggered_deal_id');
    }

    /**
     * Payable only once the owner sets a real amount. The amount is
     * UNDECIDED (config 0), so a recorded row with amount 0 is never
     * payable. Do not guess a price here.
     */
    public function isPayable(): bool
    {
        return $this->status === self::STATUS_PAYABLE && (int) $this->amount_minor > 0;
    }
}
