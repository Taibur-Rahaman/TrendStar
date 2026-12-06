<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whitelisting licence: a brand pays to run the creator's content as a
 * Partnership Ad. The licence is requested first (platform, duration,
 * exclusivity), then activate() — the 1-click step — starts the clock:
 * expiry = activation + duration. The fee is part of the deal amount,
 * so the 30% platform cut applies to it.
 *
 * Real Partnership Ad creation in Meta is NOT built here: it needs live
 * Meta credentials and the creator's ad-account permission.
 */
class WhitelistingLicense extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration_days' => 'integer',
            'is_exclusive' => 'boolean',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
