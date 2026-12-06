<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * PayoutMethod — merged Lane B schema model + Lane C behaviour.
 * MERGE: Lane C's hashFor()/maskedAccount() + hidden account_ref kept;
 * Lane B's SoftDeletes + is_verified casts + payouts()/referralPayouts()
 * relations added.
 */
class PayoutMethod extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['account_ref'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function referralPayouts(): HasMany
    {
        return $this->hasMany(ReferralPayout::class);
    }

    /** One-way hash used to detect the same phone/bKash number on both sides of a deal. */
    public static function hashFor(string $type, string $accountRef): string
    {
        return hash('sha256', mb_strtolower($type).'|'.preg_replace('/\D+/', '', $accountRef));
    }

    /** Masked for display: only the last 2 digits are ever shown. */
    public function maskedAccount(): string
    {
        $digits = preg_replace('/\D+/', '', $this->account_ref ?? '');

        return ucfirst($this->type).' ****'.substr($digits, -2);
    }

    /** Lane D helper: hash of the bare reference (no type prefix). */
    public static function hashRef(string $ref): string
    {
        return hash('sha256', mb_strtolower(preg_replace('/\s+/', '', $ref) ?? ''));
    }
}
