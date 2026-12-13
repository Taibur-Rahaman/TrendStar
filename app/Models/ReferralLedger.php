<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ReferralLedger — merged Lane B/D schema model + Lane G behaviour.
 * MERGE: ONE ledger table — Lane B's singular `referral_ledger` (Lane G's
 * plural `referral_ledgers` CREATE was dropped). saving() mirrors Lane G's
 * columns into Lane B's and back (first/position user ids, shares, rates,
 * totals, deal_number <-> decay_deal_no; WS-6: the legacy
 * decaying_rate_bps column now holds the total allocated rate,
 * first_bps + position_bps). Status vocabulary is UNIFIED
 * (Batch 2, referral cleanup): every writer stores 'pending' for an
 * unpaid row and 'paid' once marked paid — the old Lane G 'finalised'
 * status is gone. `finalised_at` is NOT a status: it is the timestamp
 * recording when the row was locked in at deal completion, and it stays
 * (it is also what the monthly payout aggregation windows on).
 */
class ReferralLedger extends Model
{
    /** Unpaid: the split is locked in, no payout recorded yet. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    protected $table = 'referral_ledger';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'decay_deal_no' => 'integer',
            'decaying_rate_bps' => 'integer',
            'first_referrer_rate_bps' => 'integer',
            'first_referrer_share_minor' => 'integer',
            'finalised_at' => 'datetime',
            'paid_at' => 'datetime',
            'position_holder_rate_bps' => 'integer',
            'position_holder_share_minor' => 'integer',
            'total_referral_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ReferralLedger $ledger) {
            if (empty($ledger->first_referrer_id) && ! empty($ledger->first_referrer_user_id)) {
                $ledger->first_referrer_id = $ledger->first_referrer_user_id;
            }
            if (empty($ledger->first_referrer_user_id) && ! empty($ledger->first_referrer_id)) {
                $ledger->first_referrer_user_id = $ledger->first_referrer_id;
            }
            if (empty($ledger->position_holder_id) && ! empty($ledger->position_holder_user_id)) {
                $ledger->position_holder_id = $ledger->position_holder_user_id;
            }
            if (empty($ledger->position_holder_user_id) && ! empty($ledger->position_holder_id)) {
                $ledger->position_holder_user_id = $ledger->position_holder_id;
            }
            if (empty($ledger->first_referrer_share_minor) && ! empty($ledger->first_minor)) {
                $ledger->first_referrer_share_minor = $ledger->first_minor;
            }
            if (empty($ledger->first_minor) && ! empty($ledger->first_referrer_share_minor)) {
                $ledger->first_minor = $ledger->first_referrer_share_minor;
            }
            if (empty($ledger->position_holder_share_minor) && ! empty($ledger->position_minor)) {
                $ledger->position_holder_share_minor = $ledger->position_minor;
            }
            if (empty($ledger->position_minor) && ! empty($ledger->position_holder_share_minor)) {
                $ledger->position_minor = $ledger->position_holder_share_minor;
            }
            if (empty($ledger->first_referrer_rate_bps) && ! empty($ledger->first_bps)) {
                $ledger->first_referrer_rate_bps = $ledger->first_bps;
            }
            if (empty($ledger->first_bps) && ! empty($ledger->first_referrer_rate_bps)) {
                $ledger->first_bps = $ledger->first_referrer_rate_bps;
            }
            if (empty($ledger->position_holder_rate_bps) && ! empty($ledger->position_bps)) {
                $ledger->position_holder_rate_bps = $ledger->position_bps;
            }
            if (empty($ledger->position_bps) && ! empty($ledger->position_holder_rate_bps)) {
                $ledger->position_bps = $ledger->position_holder_rate_bps;
            }
            if (empty($ledger->total_referral_minor) && ! empty($ledger->total_minor)) {
                $ledger->total_referral_minor = $ledger->total_minor;
            }
            if (empty($ledger->total_minor) && ! empty($ledger->total_referral_minor)) {
                $ledger->total_minor = $ledger->total_referral_minor;
            }
            if (empty($ledger->decay_deal_no) && ! empty($ledger->deal_number)) {
                $ledger->decay_deal_no = $ledger->deal_number;
            }
            if (empty($ledger->deal_number) && ! empty($ledger->decay_deal_no)) {
                $ledger->deal_number = $ledger->decay_deal_no;
            }
            // WS-6: decaying_rate_bps holds the total allocated rate and
            // is legitimately 0 when no tier is present, so test for null
            // rather than empty() (the column is NOT NULL).
            if ($ledger->decaying_rate_bps === null && ($ledger->first_bps !== null || $ledger->position_bps !== null)) {
                $ledger->decaying_rate_bps = (int) $ledger->first_bps + (int) $ledger->position_bps;
            }
            if (empty($ledger->amount_minor) && ! empty($ledger->deal_id)) {
                $ledger->amount_minor = Deal::query()->whereKey($ledger->deal_id)->value('amount_minor');
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function firstReferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_referrer_user_id');
    }

    public function positionHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'position_holder_user_id');
    }

    public function referralPayout(): BelongsTo
    {
        return $this->belongsTo(ReferralPayout::class, 'referral_payout_id');
    }
}
