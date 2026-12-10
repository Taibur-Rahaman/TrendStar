<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BioVerification extends Model
{
    protected $guarded = ['id'];

    public const PLATFORMS = ['instagram', 'tiktok', 'youtube', 'facebook'];

    public const METHODS = ['bio_code', 'bio_link', 'business_email', 'video_comment', 'screenshot_manual'];

    protected function casts(): array
    {
        return [
            'checks_used' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'recheck_due_at' => 'datetime',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }

    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedSocialAccount::class, 'connected_social_account_id');
    }

    public function checkedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'checked_by_admin_id');
    }

    public function isExpired(): bool
    {
        return $this->status === 'pending' && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function checksRemaining(): int
    {
        return max(0, (int) config('trendstar.bio_code.max_checks', 10) - (int) $this->checks_used);
    }

    public function badgeLabel(): string
    {
        // The pill and the printed status must never disagree. A fresh
        // record is status=pending + badge=claimed, so it reads "Pending",
        // not "Claimed". The badge alone no longer drives the label:
        // 'connected' is never assigned to a BioVerification (that label
        // lives on ConnectedSocialAccount), so there is no 'connected' arm.
        return match ($this->status) {
            'verified' => 'Verified by Bio Code',
            'failed' => 'Failed',
            'expired' => 'Expired',
            'revoked' => 'Revoked',
            default => 'Pending',
        };
    }

    public function connectedSocialAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedSocialAccount::class, 'connected_social_account_id');
    }
}
