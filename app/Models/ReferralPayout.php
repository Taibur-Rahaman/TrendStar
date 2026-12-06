<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ReferralPayout — merged Lane B schema model + Lane G behaviour.
 * MERGE: saving() mirrors Lane G's user_id/period_month into Lane B's
 * referrer_user_id/month and back.
 */
class ReferralPayout extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const CHANNELS = ['bKash', 'Nagad'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'total_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ReferralPayout $payout) {
            if (empty($payout->referrer_user_id) && ! empty($payout->user_id)) {
                $payout->referrer_user_id = $payout->user_id;
            }
            if (empty($payout->user_id) && ! empty($payout->referrer_user_id)) {
                $payout->user_id = $payout->referrer_user_id;
            }
            if (empty($payout->month) && ! empty($payout->period_month)) {
                $payout->month = $payout->period_month;
            }
            if (empty($payout->period_month) && ! empty($payout->month)) {
                $payout->period_month = $payout->month;
            }
        });
    }

    public function referrerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function payee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payoutMethod(): BelongsTo
    {
        return $this->belongsTo(PayoutMethod::class, 'payout_method_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'paid_by_admin_id');
    }

    public function paidByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'paid_by_admin_id');
    }

    public function referralLedgers(): HasMany
    {
        return $this->hasMany(ReferralLedger::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
