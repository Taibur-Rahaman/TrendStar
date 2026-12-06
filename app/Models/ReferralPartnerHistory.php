<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ReferralPartnerHistory — merged Lane B/D schema model + Lane G behaviour.
 * MERGE: saving() bridges Lane G's reassign flow (reason/effective_from,
 * no role/date) and Lane D's admin flow (partner_role/from_date/to_date,
 * change_reason): role defaults to position_holder, from_date defaults to
 * the effective_from date or today, reason mirrors change_reason.
 */
class ReferralPartnerHistory extends Model
{
    /** Migration table is singular: referral_partner_history. */
    protected $table = 'referral_partner_history'; // MERGE: Laravel would guess referral_partner_histories.

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'from_date' => 'date',
            'to_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ReferralPartnerHistory $row) {
            if (empty($row->partner_role)) {
                $row->partner_role = 'position_holder';
            }
            if (empty($row->from_date) && ! empty($row->effective_from)) {
                $row->from_date = $row->effective_from->toDateString();
            }
            if (empty($row->from_date)) {
                $row->from_date = now()->toDateString();
            }
            if (empty($row->effective_from) && ! empty($row->from_date)) {
                $row->effective_from = $row->from_date;
            }
            if (empty($row->change_reason) && ! empty($row->reason)) {
                $row->change_reason = $row->reason;
            }
            if (empty($row->reason) && ! empty($row->change_reason)) {
                $row->reason = $row->change_reason;
            }
        });
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_user_id');
    }

    public function previousPartner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_partner_user_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'changed_by_admin_id');
    }

    public function partnerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_user_id');
    }

    public function changedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'changed_by_admin_id');
    }
}
