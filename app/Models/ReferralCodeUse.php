<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ReferralCodeUse — Lane G model + merge bridge.
 * MERGE: Lane B's table requires used_by_user_id + used_at_place, which
 * Lane G's service never sets. saving() fills used_by_user_id from the
 * code's owner and used_at_place with 'signup'.
 */
class ReferralCodeUse extends Model
{
    public const ROLE_FIRST = 'first';

    public const ROLE_POSITION = 'position';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (ReferralCodeUse $use) {
            if (empty($use->used_by_user_id) && ! empty($use->referral_code_id)) {
                $use->used_by_user_id = ReferralCode::query()->whereKey($use->referral_code_id)->value('user_id');
            }
            if (empty($use->used_at_place)) {
                $use->used_at_place = 'signup';
            }
        });
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(ReferralCode::class, 'referral_code_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }
}
