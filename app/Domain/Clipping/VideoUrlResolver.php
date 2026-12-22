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
 *    (the redirect must be followed server-side first — that is
 *    FacebookShortLinkResolver's job, G6; this class only recognises
 *    the short-link form via isFacebookShortLink());
 *  - `facebook.com/<page>/posts/<id>` (a post ID is not the video ID —
 *    it must be resolved via the post's attachments, which needs a
 *    Graph API call; facebookPostReference() below parses the
 *    deterministic part and MetaGraphSocialApiClient::
 *    resolvePostVideoId() does the API part);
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
        // unresolvable offline — null here; FacebookShortLinkResolver
        // follows share links, facebookPostReference() parses posts.
        return null;
    }

    /** @param string[] $segments */
    private function resolveInstagram(array $segments): ?array
    {
        // instagram.com/reel/<shortcode>/, instagram.com/p/<shortcode>/
        if (count($segments) >= 2 && in_array($segments[0], ['reel', 'p'], true) && $this->isShortcode($segments[1])) {
            return ['platform' => 'instagram', 'video_id' => $segments[1]];
        }

        // instagram.com/<username>/reel/<shortcode>/ (share-link form):
        // same shortcode; the username is re-read from the stored
        // post_url by instagramUsername() when Business Discovery
        // needs it — no extra column.
        if (count($segments) >= 3 && in_array($segments[1], ['reel', 'p'], true)
            && $this->isInstagramUsername($segments[0]) && $this->isShortcode($segments[2])) {
            return ['platform' => 'instagram', 'video_id' => $segments[2]];
        }

        return null;
    }

    /**
     * Username from the username form of an Instagram post URL
     * (instagram.com/<username>/reel/<shortcode>/), or null for the
     * bare /reel/<shortcode>/ form and anything unrecognised. Used by
     * the Business Discovery refresh path (PLAN.md §5.3a), which reads
     * another Professional account by username + permalink.
     */
    public function instagramUsername(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        $host = (string) preg_replace('/^(www|m|mobile)\./', '', mb_strtolower($parts['host']));

        if ($host !== 'instagram.com') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $parts['path'] ?? '/'), fn (string $s): bool => $s !== ''));

        if (count($segments) >= 3 && in_array($segments[1], ['reel', 'p'], true)
            && $this->isInstagramUsername($segments[0]) && $this->isShortcode($segments[2])) {
            return $segments[0];
        }

        return null;
    }

    /**
     * Is this a Facebook short link whose canonical URL can only be
     * learned by following its redirect server-side (G6)?
     * `fb.watch/<code>` and `facebook.com/share/r|v/<code>` (www/m/
     * mobile prefixes accepted, same as resolveVideo()). Form only —
     * scheme/host safety for actually fetching it is
     * FacebookShortLinkResolver's allowlist, not this predicate.
     */
    public function isFacebookShortLink(string $url): bool
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'])) {
            return false;
        }

        $host = (string) preg_replace('/^(www|m|mobile)\./', '', mb_strtolower($parts['host']));
        $segments = array_values(array_filter(explode('/', $parts['path'] ?? '/'), fn (string $s): bool => $s !== ''));

        if ($host === 'fb.watch') {
            return count($segments) === 1 && $this->isShortcode($segments[0]);
        }

        return $host === 'facebook.com'
            && count($segments) === 3
            && $segments[0] === 'share'
            && in_array($segments[1], ['r', 'v'], true)
            && $this->isShortcode($segments[2]);
    }

    /**
     * Deterministic part of a Facebook post URL (G6):
     * `facebook.com/<page>/posts/<post-id>` and the page-less
     * `facebook.com/posts/<post-id>`.
     *
     * A post ID is NOT a video ID, so this never feeds
     * external_video_id directly. `graph_post_id` is the Graph node
     * ID (`{page-id}_{post-id}`) and is only constructible when the
     * page segment is the numeric Page ID and the post ID is numeric;
     * with a page username (the common pasted form) or a `pfbid…`
     * post ID it is null, and resolving further would need a Page
     * lookup this codebase does not pretend to have verified.
     *
     * @return array{page: string|null, post_id: string, graph_post_id: string|null}|null
     */
    public function facebookPostReference(string $url): ?array
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        $host = (string) preg_replace('/^(www|m|mobile)\./', '', mb_strtolower($parts['host']));

        if ($host !== 'facebook.com') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $parts['path'] ?? '/'), fn (string $s): bool => $s !== ''));

        $page = null;
        $postId = null;

        if (count($segments) === 2 && $segments[0] === 'posts') {
            $postId = $segments[1];
        } elseif (count($segments) === 3 && $segments[1] === 'posts'
            && ! in_array(mb_strtolower($segments[0]), ['share', 'reel', 'reels', 'watch', 'posts', 'videos'], true)
            && (bool) preg_match('/^[A-Za-z0-9.]+$/', $segments[0])) {
            $page = $segments[0];
            $postId = $segments[2];
        }

        if ($postId === null || ! $this->isFacebookPostId($postId)) {
            return null;
        }

        return [
            'page' => $page,
            'post_id' => $postId,
            'graph_post_id' => ($page !== null && $this->isNumericId($page) && $this->isNumericId($postId))
                ? $page.'_'.$postId
                : null,
        ];
    }

    private function isFacebookPostId(string $value): bool
    {
        // Numeric post IDs, plus the opaque pfbid… form Facebook's
        // share sheet produces.
        return $this->isNumericId($value)
            || (bool) preg_match('/^pfbid[A-Za-z0-9]+$/', $value);
    }

    private function isInstagramUsername(string $value): bool
    {
        // Reserved first segments are routes, never usernames.
        return ! in_array(mb_strtolower($value), ['reel', 'reels', 'p', 'explore', 'accounts', 'direct', 'stories', 'tv'], true)
            && (bool) preg_match('/^[A-Za-z0-9._]{1,30}$/', $value);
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
