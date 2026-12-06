<?php

namespace App\Enums;

/**
 * Connected social platforms. Connecting is optional and read-only:
 * TrendStar only reads public follower / view totals, it never posts.
 */
enum SocialPlatform: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case Youtube = 'youtube';
    case Tiktok = 'tiktok';

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::Youtube => 'YouTube',
            self::Tiktok => 'TikTok',
        };
    }

    /** OAuth provider name used in config/services.php. */
    public function provider(): string
    {
        return match ($this) {
            self::Facebook, self::Instagram => 'meta',
            self::Youtube => 'google',
            self::Tiktok => 'tiktok',
        };
    }

    /** Read-only scopes only. No publish / write scope is ever requested. */
    public function scopes(): array
    {
        return match ($this) {
            self::Facebook => ['pages_read_engagement', 'pages_show_list'],
            self::Instagram => ['instagram_basic', 'pages_read_engagement', 'pages_show_list'],
            self::Youtube => ['youtube.readonly', 'yt-analytics.readonly'],
            self::Tiktok => ['user.info.basic', 'video.list'],
        };
    }

    public function requiresBusinessAccount(): bool
    {
        return $this === self::Instagram;
    }

    /**
     * Known data lag: platforms never give yesterday's numbers straight
     * away, so snapshots are compared against the snapshot from 30 days
     * ago, not against "yesterday".
     */
    public function dataLagHours(): int
    {
        return match ($this) {
            self::Instagram => 48,
            self::Youtube => 72,
            default => 24,
        };
    }
}
