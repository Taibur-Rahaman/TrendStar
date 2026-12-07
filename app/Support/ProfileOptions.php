<?php

namespace App\Support;

/** Fixed choice lists for the Brief 6 profile forms. Labels are English only. */
final class ProfileOptions
{
    public const PLATFORMS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
    ];

    public const LANGUAGES = [
        'bangla' => 'Bangla',
        'english' => 'English',
        'hindi' => 'Hindi',
        'urdu' => 'Urdu',
        'arabic' => 'Arabic',
    ];

    public const AUDIENCE_AGE_RANGES = ['13-17', '18-24', '25-34', '35-44', '45+'];

    public const DELIVERABLE_TYPES = [
        'reel' => 'Reel',
        'story' => 'Story',
        'feed_post' => 'Feed post',
        'carousel' => 'Carousel',
        'short' => 'Short',
        'long_video' => 'Long video integration',
        'live' => 'Live session',
    ];

    public const AVAILABILITY_STATUSES = [
        'available' => 'Available',
        'busy' => 'Busy',
        'blocked' => 'Not taking work',
    ];

    public const MAX_PORTFOLIO_ITEMS = 5;

    public static function categories(): array
    {
        return (array) config('trendstar.categories', []);
    }
}
