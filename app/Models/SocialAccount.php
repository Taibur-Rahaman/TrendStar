<?php

namespace App\Models;

use App\Enums\SocialPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One connected social account. Tokens are encrypted at rest and expire
 * after 60 days; disconnecting wipes the tokens but keeps snapshots.
 */
class SocialAccount extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'connected',
    ];

    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(SocialStatSnapshot::class);
    }

    public function latestSnapshot(): ?SocialStatSnapshot
    {
        return $this->snapshots()->latest('snapshot_date')->first();
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function isExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }

    /** True when the token expires within the reconnect-reminder window (7 days). */
    public function needsReconnectReminder(): bool
    {
        if (! $this->isConnected() || $this->token_expires_at === null) {
            return false;
        }

        return $this->token_expires_at->isFuture()
            && $this->token_expires_at->lessThanOrEqualTo(now()->addDays((int) config('trendstar.social.reconnect_reminder_days', 7)));
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /** Disconnect: wipe tokens, keep the snapshots (history stays readable). */
    public function disconnect(): void
    {
        $this->forceFill([
            'status' => 'disconnected',
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
        ])->save();
    }
}
