<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security-headers sweep (2026-12-26). No header middleware existed
 * before; .htaccess/server config in the repo set none of these.
 *
 * CSP ships REPORT-ONLY on purpose: several Blade views use inline
 * scripts/styles, so enforcing now could break pages. Enforcement is
 * Sir's call after report-only violations are reviewed. HSTS is NOT
 * set here: it must only be enabled once live HTTPS is confirmed at
 * deploy time (flagged for Sir, not hardcoded).
 *
 * Permissions-Policy disables camera/microphone/geolocation: verified
 * unused (no getUserMedia/geolocation/mediaDevices anywhere in
 * resources/, app/ or public/).
 */
final class SecurityHeaders
{
    /** @var array<string, string> */
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        // No view embeds TrendStar in a frame (no <iframe> usage of our
        // own pages); deny framing outright, mirrored by frame-ancestors.
        'X-Frame-Options' => 'DENY',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        'Content-Security-Policy-Report-Only' => "default-src 'self'; "
            ."script-src 'self' 'unsafe-inline'; "
            ."style-src 'self' 'unsafe-inline'; "
            ."img-src 'self' data: https:; "
            ."font-src 'self' data:; "
            ."connect-src 'self'; "
            ."frame-ancestors 'none'; "
            ."base-uri 'self'; "
            ."form-action 'self' https:; "
            ."object-src 'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
