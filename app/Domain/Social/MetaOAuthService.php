<?php

namespace App\Domain\Social;

use App\Enums\SocialPlatform;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Live Meta (Facebook Login) OAuth calls for the Page-connection flow
 * (DESIGN.md §3.2, final-product plan WS-2).
 *
 * Flow: authorization code → short-lived user token → long-lived
 * (~60-day) user token (`fb_exchange_token`) → `GET /me/accounts`
 * (per-Page Page access tokens) → for Instagram, `GET /{page-id}` for
 * the linked Instagram Professional account.
 *
 * Every call is a plain `Http` call, so tests fake it with `Http::fake`
 * — no live Meta app, no live keys. Nothing here stores a token: the
 * caller (OAuthConnectService) decides what is persisted, encrypted.
 * Secrets are sent only to graph.facebook.com over HTTPS, as query
 * parameters, exactly as Meta's server-side login flow specifies.
 * Error responses never leak the raw Graph message to the user; the
 * Graph error code/message are logged (no token in the log context).
 */
final class MetaOAuthService
{
    public const API_VERSION = 'v27.0';

    private const GRAPH_BASE = 'https://graph.facebook.com/';

    public function isConfigured(): bool
    {
        return $this->clientId() !== null && $this->clientId() !== ''
            && $this->clientSecret() !== null && $this->clientSecret() !== '';
    }

    /**
     * Exchange the authorization code for a long-lived user token.
     *
     * @return array{access_token: string, expires_in: int}
     */
    public function exchangeCodeForLongLivedToken(SocialPlatform $platform, string $code): array
    {
        $short = $this->getAccessToken([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri($platform),
            'client_secret' => $this->clientSecret(),
            'code' => $code,
        ], 'Facebook could not verify that authorization code. No account was connected.');

        $long = $this->getAccessToken([
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'fb_exchange_token' => $short['access_token'],
        ], 'Facebook would not exchange that login for a long-lived token. No account was connected.');

        return $long;
    }

    /**
     * Pages the user granted the app access to, with a Page access token
     * per Page.
     *
     * @return array<int, array{id: string, name: string, access_token: string}>
     */
    public function fetchPages(string $userToken): array
    {
        $response = Http::timeout(15)->get(self::GRAPH_BASE.self::API_VERSION.'/me/accounts', [
            'access_token' => $userToken,
        ]);

        $data = $this->decoded($response, 'Facebook would not list your Pages. No account was connected.');

        $pages = [];
        foreach ((is_array($data['data'] ?? null) ? $data['data'] : []) as $page) {
            if (! is_array($page) || ! isset($page['id'], $page['access_token']) || ! is_string($page['id']) || ! is_string($page['access_token'])) {
                continue;
            }

            $pages[] = [
                'id' => $page['id'],
                'name' => is_string($page['name'] ?? null) ? $page['name'] : '',
                'access_token' => $page['access_token'],
            ];
        }

        return $pages;
    }

    /** Permission names Meta reports as granted for this user token. */
    public function fetchGrantedScopes(string $userToken): array
    {
        $response = Http::timeout(15)->get(self::GRAPH_BASE.self::API_VERSION.'/me/permissions', [
            'access_token' => $userToken,
        ]);

        $data = $this->decoded($response, 'Facebook would not confirm the granted permissions. No account was connected.');

        $granted = [];
        foreach ((is_array($data['data'] ?? null) ? $data['data'] : []) as $row) {
            if (is_array($row) && ($row['status'] ?? null) === 'granted' && is_string($row['permission'] ?? null)) {
                $granted[] = $row['permission'];
            }
        }

        return $granted;
    }

    /**
     * The Instagram Professional (Business/Creator) account linked to a
     * Page, if any. Personal Instagram accounts have no such link and
     * return null — they cannot be read, honestly, by design.
     *
     * @return array{id: string, username: string}|null
     */
    public function fetchInstagramAccount(string $pageId, string $pageToken): ?array
    {
        $response = Http::timeout(15)->get(self::GRAPH_BASE.self::API_VERSION.'/'.rawurlencode($pageId), [
            'fields' => 'instagram_business_account{id,username}',
            'access_token' => $pageToken,
        ]);

        $data = $this->decoded($response, 'Facebook would not confirm the Instagram account linked to that Page. No account was connected.');

        $linked = $data['instagram_business_account'] ?? null;

        if (! is_array($linked) || ! isset($linked['id']) || ! is_string($linked['id'])) {
            return null;
        }

        return [
            'id' => $linked['id'],
            'username' => is_string($linked['username'] ?? null) ? $linked['username'] : '',
        ];
    }

    private function clientId(): ?string
    {
        $value = config('services.meta.client_id');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function clientSecret(): ?string
    {
        $value = config('services.meta.client_secret');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function redirectUri(SocialPlatform $platform): string
    {
        return route('social-accounts.callback', ['platform' => $platform->value]);
    }

    /**
     * One `GET /oauth/access_token` call (code exchange or
     * `fb_exchange_token` exchange).
     *
     * @return array{access_token: string, expires_in: int}
     */
    private function getAccessToken(array $query, string $failureMessage): array
    {
        $response = Http::timeout(15)->get(self::GRAPH_BASE.self::API_VERSION.'/oauth/access_token', $query);

        $data = $this->decoded($response, $failureMessage);

        if (! isset($data['access_token']) || ! is_string($data['access_token']) || $data['access_token'] === '') {
            throw new InvalidArgumentException($failureMessage);
        }

        return [
            'access_token' => $data['access_token'],
            // Meta returns ~5184000s (60 days) for the long-lived token
            // and a few hours for the short-lived one; default to 0
            // (unknown) rather than guessing when it is absent.
            'expires_in' => isset($data['expires_in']) && is_numeric($data['expires_in']) ? (int) $data['expires_in'] : 0,
        ];
    }

    /** Decode a Graph response or throw a user-safe error for any failure. */
    private function decoded(\Illuminate\Http\Client\Response $response, string $failureMessage): array
    {
        if (! $response->successful()) {
            $this->logGraphError($response);
            throw new InvalidArgumentException($failureMessage);
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new InvalidArgumentException($failureMessage);
        }

        if (isset($data['error']) && is_array($data['error'])) {
            $this->logGraphError($response);
            throw new InvalidArgumentException($failureMessage);
        }

        return $data;
    }

    /** Log only the Graph error code/message — never a token or URL. */
    private function logGraphError(\Illuminate\Http\Client\Response $response): void
    {
        $error = $response->json('error');

        Log::warning('Meta Graph OAuth call failed', [
            'code' => is_array($error) ? ($error['code'] ?? null) : null,
            'message' => is_array($error) ? ($error['message'] ?? null) : null,
        ]);
    }
}
