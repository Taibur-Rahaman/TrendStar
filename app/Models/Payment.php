<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Payment — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's deal_id/user_id/reference/fee_minor
 * into Lane B's payable (deal)/payer_user_id/gateway_ref/gateway_fee_minor
 * and back, and fills Lane B's required uuid.
 */
class Payment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'gateway_fee_minor' => 'integer',
            'meta' => 'array',
            'paid_at' => 'datetime',
            'payable_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Payment $payment) {
            if (empty($payment->uuid)) {
                $payment->uuid = (string) Str::uuid();
            }
            if (empty($payment->payer_user_id) && ! empty($payment->user_id)) {
                $payment->payer_user_id = $payment->user_id;
            }
            if (empty($payment->user_id) && ! empty($payment->payer_user_id)) {
                $payment->user_id = $payment->payer_user_id;
            }
            if (empty($payment->payable_id) && ! empty($payment->deal_id)) {
                $payment->payable_type = 'deal';
                $payment->payable_id = $payment->deal_id;
            }
            if (empty($payment->deal_id) && $payment->payable_type === 'deal' && ! empty($payment->payable_id)) {
                $payment->deal_id = $payment->payable_id;
            }
            if (empty($payment->gateway_ref) && ! empty($payment->reference)) {
                $payment->gateway_ref = $payment->reference;
            }
            if (empty($payment->reference) && ! empty($payment->gateway_ref)) {
                $payment->reference = $payment->gateway_ref;
            }
            if (empty($payment->gateway_fee_minor) && ! empty($payment->fee_minor)) {
                $payment->gateway_fee_minor = $payment->fee_minor;
            }
            if (empty($payment->fee_minor) && ! empty($payment->gateway_fee_minor)) {
                $payment->fee_minor = $payment->gateway_fee_minor;
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
