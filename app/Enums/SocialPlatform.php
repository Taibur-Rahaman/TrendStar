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

    /**
     * Scopes requested at connect time. No publish / write scope is ever
     * requested — TrendStar only reads. The two `manage_*` scopes are
     * Meta-required for the Page-connection flow (DESIGN.md §3): listing
     * a creator's Pages and reading their videos/insights needs
     * `pages_manage_engagement` + `read_insights`, and reading a linked
     * Instagram Professional account needs `instagram_manage_insights`.
     * They are used read-only here; no code path posts, comments, or
     * otherwise writes to Facebook or Instagram.
     */
    public function scopes(): array
    {
        return match ($this) {
            self::Facebook => ['pages_show_list', 'pages_read_engagement', 'pages_manage_engagement', 'read_insights'],
            self::Instagram => ['instagram_basic', 'instagram_manage_insights', 'pages_show_list', 'pages_read_engagement'],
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
