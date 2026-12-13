<?php

namespace App\Domain\Clipping;

/**
 * Pure URL → platform + video ID resolver (no HTTP).
 *
 * Parses the video ID out of a pasted link so the nightly refresh can ask
 * the platform API for that video's views (see DESIGN.md §4). Official
 * Meta APIs have no URL → stats endpoint, so the ID must be parsed
 * server-side first.
 *
 * Unresolvable offline — returns null, NOT a guess:
 *  - `fb.watch/<code>` and `facebook.com/share/r|v/<code>` short links
 *    (the redirect must be followed server-side first);
 *  - `facebook.com/<page>/posts/<id>` (a post ID is not the video ID —
 *    it must be resolved via the post's attachments / the Page's videos
 *    edge, which needs an API call);
 *  - anything that is not a recognised video URL (the opaque `post_url`
 *    is stored exactly as today).
 */
final class VideoUrlResolver
{
    /**
     * @return array{platform: string, video_id: string}|null
     */
    public function resolveVideo(string $url): ?array
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        $host = mb_strtolower($parts['host']);
        // Accept www./m./mobile. prefixes; anything else (e.g. a lookalike
        // subdomain) does not resolve.
        $host = (string) preg_replace('/^(www|m|mobile)\./', '', $host);
        $path = $parts['path'] ?? '/';
        $segments = array_values(array_filter(explode('/', $path), fn (string $s): bool => $s !== ''));
        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        return match ($host) {
            'facebook.com' => $this->resolveFacebook($segments, $query),
            'fb.watch' => null,
            'instagram.com' => $this->resolveInstagram($segments),
            'youtube.com' => $this->resolveYoutube($segments, $query),
            'youtu.be' => $this->resolveYoutubeShort($segments),
            'tiktok.com' => $this->resolveTiktok($segments),
            default => null,
        };
    }

    /** @param string[] $segments @param array<string, mixed> $query */
    private function resolveFacebook(array $segments, array $query): ?array
    {
        if ($segments === []) {
            return null;
        }

        // facebook.com/reel/<id>/, facebook.com/reels/<id>/
        if (in_array($segments[0], ['reel', 'reels'], true) && isset($segments[1]) && $this->isNumericId($segments[1])) {
            return ['platform' => 'facebook', 'video_id' => $segments[1]];
        }

        // facebook.com/watch/?v=<id> (tracking params stripped — only v is read)
        if ($segments[0] === 'watch' && isset($query['v']) && is_string($query['v']) && $this->isNumericId($query['v'])) {
            return ['platform' => 'facebook', 'video_id' => $query['v']];
        }

        // facebook.com/<page>/videos/<id>/
        if (count($segments) >= 3 && $segments[1] === 'videos' && $this->isNumericId($segments[2])) {
            return ['platform' => 'facebook', 'video_id' => $segments[2]];
        }

        // facebook.com/<page>/posts/<id> and facebook.com/share/r|v/<code>:
        // unresolvable offline — null, documented above.
        return null;
    }

    /** @param string[] $segments */
    private function resolveInstagram(array $segments): ?array
    {
        // instagram.com/reel/<shortcode>/, instagram.com/p/<shortcode>/
        if (count($segments) >= 2 && in_array($segments[0], ['reel', 'p'], true) && $this->isShortcode($segments[1])) {
            return ['platform' => 'instagram', 'video_id' => $segments[1]];
        }

        return null;
    }

    /** @param string[] $segments @param array<string, mixed> $query */
    private function resolveYoutube(array $segments, array $query): ?array
    {
        // youtube.com/watch?v=<id>
        if (($segments[0] ?? null) === 'watch' && isset($query['v']) && is_string($query['v']) && $this->isShortcode($query['v'])) {
            return ['platform' => 'youtube', 'video_id' => $query['v']];
        }

        // youtube.com/shorts/<id>
        if (count($segments) >= 2 && $segments[0] === 'shorts' && $this->isShortcode($segments[1])) {
            return ['platform' => 'youtube', 'video_id' => $segments[1]];
        }

        // youtube.com/embed/<id> (Share → Embed)
        if (count($segments) >= 2 && $segments[0] === 'embed' && $this->isShortcode($segments[1])) {
            return ['platform' => 'youtube', 'video_id' => $segments[1]];
        }

        return null;
    }

    /** @param string[] $segments */
    private function resolveYoutubeShort(array $segments): ?array
    {
        // youtu.be/<id>
        if (count($segments) >= 1 && $this->isShortcode($segments[0])) {
            return ['platform' => 'youtube', 'video_id' => $segments[0]];
        }

        return null;
    }

    /** @param string[] $segments */
    private function resolveTiktok(array $segments): ?array
    {
        // tiktok.com/@user/video/<id>
        if (count($segments) >= 3 && $segments[1] === 'video' && $this->isNumericId($segments[2])) {
            return ['platform' => 'tiktok', 'video_id' => $segments[2]];
        }

        return null;
    }

    private function isNumericId(string $value): bool
    {
        return (bool) preg_match('/^\d+$/', $value);
    }

    private function isShortcode(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]+$/', $value);
    }
}
