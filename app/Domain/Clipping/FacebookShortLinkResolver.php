<?php

namespace App\Domain\Clipping;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Server-side resolution of Facebook short links (PLAN.md gap G6):
 * `fb.watch/<code>` and `facebook.com/share/r|v/<code>` carry no video
 * ID, so the redirect chain is followed here until the canonical
 * facebook.com URL appears, and that URL is fed through the pure
 * VideoUrlResolver exactly like a pasted canonical link.
 *
 * SSRF posture — the pasted URL is creator-controlled, so this is
 * deliberately paranoid:
 *  - https only, on the initial URL and on every redirect hop (an
 *    http downgrade hop is refused, never followed);
 *  - exact host allowlist (facebook.com / fb.watch with www/m/mobile
 *    prefixes) checked BEFORE each request is made — the HTTP client
 *    never auto-follows redirects (`allow_redirects` off), so a hop
 *    to any other host (evil.example, a lookalike subdomain, a
 *    private/loopback literal) is refused without a request to it;
 *  - no userinfo, no non-443 port, no credentials, no cookies sent;
 *  - at most MAX_REDIRECTS hops, visited-URL loop detection, short
 *    per-hop timeout, response body never read (streamed/discarded).
 *
 * Dormant/safe on any failure — offline, DNS error, non-redirect
 * response, unresolvable canonical URL: returns null, the same
 * "no resolved video" outcome the pure resolver gives today. It
 * never throws to the caller and never invents a video ID or a view
 * count. Residual risk, recorded honestly: the allowlist pins host
 * NAMES, not resolved IPs (no IP pinning), so it relies on public
 * DNS for facebook.com/fb.watch being trustworthy — the standard
 * posture for following a platform's own short links.
 */
final class FacebookShortLinkResolver
{
    private const MAX_REDIRECTS = 5;

    private const TIMEOUT_SECONDS = 5;

    /** @var string[] exact hosts a request may ever be sent to */
    private const ALLOWED_HOSTS = [
        'facebook.com',
        'www.facebook.com',
        'm.facebook.com',
        'mobile.facebook.com',
        'fb.watch',
        'www.fb.watch',
    ];

    public function __construct(
        private readonly VideoUrlResolver $urls = new VideoUrlResolver,
    ) {}

    /**
     * @return array{platform: string, video_id: string}|null
     */
    public function resolveVideo(string $url): ?array
    {
        // Canonical links resolve offline exactly as before — no HTTP.
        $resolved = $this->urls->resolveVideo($url);

        if ($resolved !== null) {
            return $resolved;
        }

        if (! $this->urls->isFacebookShortLink($url)) {
            return null;
        }

        $canonical = $this->followRedirects(trim($url));

        return $canonical !== null ? $this->urls->resolveVideo($canonical) : null;
    }

    /**
     * Follow the redirect chain manually, validating every hop
     * before requesting it. Returns the first URL that the pure
     * resolver can parse (without requesting it — the canonical
     * page itself is never fetched), or null.
     */
    private function followRedirects(string $url): ?string
    {
        $current = $url;
        $visited = [];

        for ($hop = 0; $hop < self::MAX_REDIRECTS; $hop++) {
            if (! $this->isAllowedUrl($current) || isset($visited[$current])) {
                return null;
            }
            $visited[$current] = true;

            try {
                $response = Http::timeout(self::TIMEOUT_SECONDS)
                    ->withOptions([
                        'allow_redirects' => false,
                        'cookies' => false,
                        'stream' => true,
                    ])
                    ->withHeaders(['Accept' => 'text/html'])
                    ->get($current);
            } catch (Throwable) {
                // Offline / DNS / TLS / timeout: no resolution this
                // run, never an exception to the caller.
                return null;
            }

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return null;
            }

            $location = $response->header('Location');

            if (! is_string($location) || trim($location) === '') {
                return null;
            }

            $next = $this->absoluteUrl(trim($location), $current);

            if ($next === null || ! $this->isAllowedUrl($next)) {
                return null;
            }

            // Canonical video URL reached: hand it to the pure
            // resolver instead of fetching the page.
            if ($this->urls->resolveVideo($next) !== null) {
                return $next;
            }

            // Another short link (or an intermediate facebook.com
            // hop): keep following, within the hop cap. Anything
            // else on an allowed host that does not resolve (login
            // wall, /posts/<id>, homepage) also gets its chance to
            // redirect further — bounded by the same cap.
            $current = $next;
        }

        return null;
    }

    /**
     * https + exact allowlisted host + no userinfo + no non-443
     * port. Anything else is never requested.
     */
    private function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        if (mb_strtolower($parts['scheme']) !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }

        return in_array(mb_strtolower($parts['host']), self::ALLOWED_HOSTS, true);
    }

    /** Resolve a possibly-relative Location against the current URL. */
    private function absoluteUrl(string $location, string $current): ?string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }

        $parts = parse_url($current);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        // Path-relative: replace the current path's last segment.
        $directory = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');

        return $origin.$directory.$location;
    }
}
