<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ReferralCode — merged Lane B schema model + Lane G behaviour.
 * MERGE: Lane G's status (active|revoked) and Lane B's is_active boolean
 * are mirrored both ways. Lane B's referralCodeUses() typo (ReferralCodeUs)
 * is fixed to ReferralCodeUse here.
 */
class ReferralCode extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ReferralCode $code) {
            if (empty($code->status)) {
                $code->status = $code->is_active === false ? self::STATUS_REVOKED : self::STATUS_ACTIVE;
            }
            if ($code->is_active === null) {
                $code->is_active = $code->status === self::STATUS_ACTIVE;
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(ReferralCodeUse::class);
    }

    public function referralCodeUses(): HasMany
    {
        return $this->hasMany(ReferralCodeUse::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
