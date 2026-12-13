<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Real Meta Graph API client for per-video views (DESIGN.md §8.5).
 *
 * GET https://graph.facebook.com/v27.0/{video-id}?fields=views,post_views
 * with the creator's Page access token from the connected SocialAccount.
 *
 * Only usable for Pages the creator connected to TrendStar (the OAuth
 * login flow is a separate later build): for any other video the API
 * errors instead of returning a count, and every access error maps to
 * null — "no snapshot this run", never 0.
 *
 * `totalsFor()` throws, same pattern as before: live account totals are
 * not implemented.
 */
final class MetaGraphSocialApiClient implements SocialApiClient
{
    public const API_VERSION = 'v27.0';

    public function totalsFor(SocialAccount $account): array
    {
        throw new RuntimeException('Live social API clients are not implemented yet.');
    }

    public function fetchVideoViews(SocialAccount $account, string $videoId): ?int
    {
        if ($videoId === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $videoId)) {
            return null;
        }

        $token = $account->access_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            'https://graph.facebook.com/'.self::API_VERSION.'/'.rawurlencode($videoId),
            [
                'fields' => 'views,post_views',
                'access_token' => $token,
            ],
        );

        if (! $response->successful()) {
            // Access errors (100/33 unsupported get request, 200
            // permissions error, 10 permission denied, 190 token
            // expired) and any other failure: no snapshot this run.
            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        // `views` is the primary public figure; `post_views` is the
        // fallback when the node reports only that field.
        foreach (['views', 'post_views'] as $field) {
            if (isset($data[$field]) && is_numeric($data[$field])) {
                return (int) $data[$field];
            }
        }

        return null;
    }
}
