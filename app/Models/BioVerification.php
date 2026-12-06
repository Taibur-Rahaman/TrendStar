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
        return match ($this->badge) {
            'verified_bio' => 'Verified by Bio Code',
            'connected' => 'Connected',
            default => 'Claimed',
        };
    }

    public function connectedSocialAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedSocialAccount::class, 'connected_social_account_id');
    }
}
