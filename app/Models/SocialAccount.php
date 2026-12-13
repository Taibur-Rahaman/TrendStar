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
            // Long-lived (~60-day) user token behind the Page token,
            // encrypted at rest like access_token. Never logged.
            'user_access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_error_at' => 'datetime',
            'metadata' => 'array',
            'scopes_granted' => 'array',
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

    /** True when the connection is broken and the creator must reconnect. */
    public function needsReconnect(): bool
    {
        // Date-expired tokens (marked `expired` by the nightly job) and
        // error-broken ones (Graph 190, see markTokenInvalid) both need a
        // clean re-run of the connect flow. A manual disconnect has no
        // error code, so it shows as plain "not connected", not a
        // reconnect state.
        if ($this->status === 'expired') {
            return true;
        }

        return $this->status === 'disconnected'
            && $this->connected_at !== null
            && $this->last_error_code !== null;
    }

    /**
     * Graph said the token is invalid or expired (error 190, or a failed
     * refresh): the connection is dead. Wipe every token, keep the Page
     * identity + snapshots so the UI can say *which* Page to reconnect.
     * Re-auth is a clean re-run of the same connect flow.
     */
    public function markTokenInvalid(?int $errorCode = null): void
    {
        $this->forceFill([
            'status' => 'disconnected',
            'access_token' => null,
            'refresh_token' => null,
            'user_access_token' => null,
            'token_expires_at' => null,
            'last_error_code' => $errorCode !== null ? (string) $errorCode : null,
            'last_error_at' => now(),
        ])->save();
    }

    /** Disconnect: wipe tokens, keep the snapshots (history stays readable). */
    public function disconnect(): void
    {
        $this->forceFill([
            'status' => 'disconnected',
            'access_token' => null,
            'refresh_token' => null,
            'user_access_token' => null,
            'token_expires_at' => null,
            'last_error_code' => null,
            'last_error_at' => null,
        ])->save();
    }
}
