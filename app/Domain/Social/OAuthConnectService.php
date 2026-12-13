<?php

namespace App\Domain\Social;

use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Connect flow for social accounts (optional, read-only).
 *
 * Facebook / Instagram (provider `meta`) run the real Page-connection
 * flow (DESIGN.md §3.2, final-product plan WS-2): Facebook Login →
 * short-lived user token → long-lived (~60-day) user token
 * (`fb_exchange_token`) → `GET /me/accounts` → the per-Page Page access
 * token is stored encrypted on the creator's SocialAccount, together
 * with the long-lived user token and the Page identity. Instagram
 * connects the Professional account linked to one of those Pages
 * (`instagram_business_account`); a personal Instagram account has no
 * such link and is refused honestly — it cannot be read.
 *
 * Sandbox token exchange works end-to-end until the Meta / Google /
 * TikTok apps exist. The live exchange deliberately throws until the
 * provider credentials are set, and is not implemented beyond that:
 * no live OAuth app exists yet, so no live token is ever fetched.
 */
final class OAuthConnectService
{
    public function __construct(private readonly MetaOAuthService $meta = new MetaOAuthService) {}
    /**
     * M4: sandbox mode is only real in local/testing environments, even if
     * the env flag is set. In production the flag is ignored, so a live
     * callback can never mint a self-asserted "connected" account.
     */
    public function isSandbox(): bool
    {
        return (bool) config('trendstar.social.sandbox', false)
            && app()->environment('local', 'testing');
    }

    /** Authorization URL for the provider, with a CSRF state stored server-side. */
    public function authorizationUrl(SocialPlatform $platform, User $user): string
    {
        $state = Str::random(40);
        Cache::put($this->stateKey($user), $state, now()->addMinutes(10));

        $base = match ($platform->provider()) {
            'meta' => 'https://www.facebook.com/v19.0/dialog/oauth',
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth',
            default => 'https://www.tiktok.com/v2/auth/authorize/',
        };

        $query = http_build_query([
            'client_id' => $this->clientId($platform),
            'redirect_uri' => route('social-accounts.callback', ['platform' => $platform->value]),
            'response_type' => 'code',
            'scope' => implode($platform->provider() === 'google' ? ' ' : ',', $platform->scopes()),
            'state' => $state,
            // Re-ask for any permission the creator declined last time,
            // so a reconnect can repair a half-granted connection.
            ...( $platform->provider() === 'meta' ? ['auth_type' => 'rerequest'] : []),
        ]);

        return $base.'?'.$query;
    }

    /**
     * Handle the provider callback. Validates the CSRF state, then
     * exchanges the code for a token (sandbox fixture until live apps exist).
     *
     * Meta platforms take the Page-connection path below; every failure
     * there throws before anything is stored, so a denied or invalid
     * code never leaves a half-connected account behind.
     */
    public function handleCallback(SocialPlatform $platform, string $state, string $code, User $user): SocialAccount
    {
        $expected = Cache::get($this->stateKey($user));
        if ($expected === null || ! hash_equals((string) $expected, $state)) {
            throw new InvalidArgumentException('Invalid OAuth state. Please try connecting again.');
        }
        Cache::forget($this->stateKey($user));

        if ($code === '') {
            throw new InvalidArgumentException('Missing authorization code.');
        }

        if ($platform->provider() === 'meta') {
            return $this->handleMetaCallback($platform, $code, $user);
        }

        $token = $this->exchangeCode($platform, $code);

        return SocialAccount::updateOrCreate(
            ['user_id' => $user->id, 'platform' => $platform],
            [
                'provider_account_id' => $token['provider_account_id'],
                'access_token' => $token['access_token'],
                'refresh_token' => $token['refresh_token'],
                'token_expires_at' => $token['expires_at'],
                'status' => 'connected',
                'connected_at' => now(),
            ],
        );
    }

    /**
     * Facebook / Instagram Page-connection flow (DESIGN.md §3.2).
     *
     * Code → long-lived user token → /me/accounts → per-Page Page token.
     * Facebook stores the first granted Page's token; Instagram stores
     * the first Page that has a linked Professional account. One row per
     * (user, platform) is kept (see the unique index on social_accounts):
     * a creator with several Pages connects the one they grant, and the
     * stored Page name is shown in the UI so they can see which one it
     * is. Supporting several Pages per creator is a later change, not
     * faked here by storing extra tokens anywhere unencrypted.
     */
    private function handleMetaCallback(SocialPlatform $platform, string $code, User $user): SocialAccount
    {
        if ($this->isSandbox()) {
            return $this->storeSandboxMetaAccount($platform, $user);
        }

        if (! $this->meta->isConfigured()) {
            throw new RuntimeException("Live OAuth is not configured for {$platform->label()}: set the meta credentials in .env first.");
        }

        $longLived = $this->meta->exchangeCodeForLongLivedToken($platform, $code);
        $userToken = $longLived['access_token'];
        // The long-lived token lives ~60 days (expires_in 5184000s);
        // the Page token derived from it has no expiry, but the row's
        // expiry tracks the user token so the reconnect reminder fires
        // before re-auth is needed.
        $expiresAt = $longLived['expires_in'] > 0
            ? now()->addSeconds($longLived['expires_in'])
            : now()->addDays((int) config('trendstar.social.token_expiry_days', 60));

        $pages = $this->meta->fetchPages($userToken);

        if ($pages === []) {
            throw new InvalidArgumentException('No Facebook Page was shared with TrendStar. Reconnect and grant access to at least one Page in the Facebook dialog.');
        }

        $granted = $this->meta->fetchGrantedScopes($userToken);

        if ($platform === SocialPlatform::Facebook) {
            return $this->storePageAccount($user, $platform, $pages[0], $userToken, $expiresAt, $granted, null);
        }

        // Instagram: the first Page with a linked Professional account
        // wins. A Page whose Instagram is personal (or unlinked) has no
        // instagram_business_account — skip it, do not guess.
        foreach ($pages as $page) {
            $instagram = $this->meta->fetchInstagramAccount($page['id'], $page['access_token']);

            if ($instagram !== null) {
                return $this->storePageAccount($user, $platform, $page, $userToken, $expiresAt, $granted, $instagram);
            }
        }

        throw new InvalidArgumentException('No Instagram Professional account is linked to the Pages you shared. Personal Instagram accounts cannot be read — link a Business or Creator account to your Facebook Page, then reconnect.');
    }

    /**
     * Store one connected Page: the Page access token goes in the
     * encrypted `access_token`, the long-lived user token in the
     * encrypted `user_access_token`, the Page identity in plain columns
     * so the UI can name it. A re-connect overwrites the same row.
     *
     * @param  array{id: string, name: string, access_token: string}  $page
     * @param  array{id: string, username: string}|null  $instagram
     */
    private function storePageAccount(User $user, SocialPlatform $platform, array $page, string $userToken, CarbonInterface $expiresAt, array $granted, ?array $instagram): SocialAccount
    {
        $attributes = [
            'provider_account_id' => $instagram !== null ? $instagram['id'] : $page['id'],
            'page_id' => $page['id'],
            'page_name' => $page['name'],
            'access_token' => $page['access_token'],
            'refresh_token' => null,
            'user_access_token' => $userToken,
            'token_expires_at' => $expiresAt,
            'scopes_granted' => $granted,
            'status' => 'connected',
            'connected_at' => now(),
            'last_error_code' => null,
            'last_error_at' => null,
        ];

        if ($instagram !== null) {
            $attributes['metadata'] = ['instagram_username' => $instagram['username']];
        }

        return SocialAccount::updateOrCreate(
            ['user_id' => $user->id, 'platform' => $platform],
            $attributes,
        );
    }

    /** Sandbox fixture: one fake Page (+ a fake linked IG account for Instagram). */
    private function storeSandboxMetaAccount(SocialPlatform $platform, User $user): SocialAccount
    {
        $page = [
            'id' => 'sandbox-page-1',
            'name' => 'Sandbox Page',
            'access_token' => 'sandbox-token-'.$platform->value.'-page-'.Str::random(16),
        ];
        $userToken = 'sandbox-token-'.$platform->value.'-user-'.Str::random(16);
        $expiresAt = now()->addDays((int) config('trendstar.social.token_expiry_days', 60));

        if ($platform === SocialPlatform::Facebook) {
            return $this->storePageAccount($user, $platform, $page, $userToken, $expiresAt, $platform->scopes(), null);
        }

        return $this->storePageAccount(
            $user,
            $platform,
            $page,
            $userToken,
            $expiresAt,
            $platform->scopes(),
            ['id' => 'sandbox-'.$platform->value, 'username' => 'sandbox.creator'],
        );
    }

    /** Disconnect: wipe tokens, keep the snapshots. */
    public function disconnect(SocialAccount $account, User $user): void
    {
        if (! $account->isOwnedBy($user)) {
            throw new InvalidArgumentException('This social account belongs to another user.');
        }

        $account->disconnect();
    }

    /** Connected accounts whose token expires within the reminder window. */
    public function expiringSoon(): Collection
    {
        $days = (int) config('trendstar.social.reconnect_reminder_days', 7);

        return SocialAccount::where('status', 'connected')
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now()->addDays($days))
            ->with('user')
            ->orderBy('token_expires_at')
            ->get();
    }

    /** Accounts whose connection broke and need a clean re-connect (see SocialAccount::needsReconnect). */
    public function needsReconnect(): Collection
    {
        return SocialAccount::where('status', 'expired')
            ->orWhere(function ($query) {
                $query->where('status', 'disconnected')
                    ->whereNotNull('connected_at')
                    ->whereNotNull('last_error_code');
            })
            ->with('user')
            ->orderBy('updated_at')
            ->get();
    }

    private function stateKey(User $user): string
    {
        return "social_oauth_state:{$user->id}";
    }

    private function clientId(SocialPlatform $platform): ?string
    {
        return match ($platform->provider()) {
            'meta' => config('services.meta.client_id'),
            'google' => config('services.google.client_id'),
            default => config('services.tiktok.client_key'),
        };
    }

    private function credentialsConfigured(SocialPlatform $platform): bool
    {
        $key = match ($platform->provider()) {
            'meta' => config('services.meta.client_id'),
            'google' => config('services.google.client_id'),
            default => config('services.tiktok.client_key'),
        };

        return $key !== null && $key !== '';
    }

    /**
     * @return array{provider_account_id: string, access_token: string, refresh_token: ?string, expires_at: CarbonInterface}
     */
    private function exchangeCode(SocialPlatform $platform, string $code): array
    {
        if ($this->isSandbox()) {
            return [
                'provider_account_id' => 'sandbox-'.$platform->value,
                'access_token' => 'sandbox-token-'.$platform->value.'-'.Str::random(16),
                'refresh_token' => null,
                'expires_at' => now()->addDays((int) config('trendstar.social.token_expiry_days', 60)),
            ];
        }

        if (! $this->credentialsConfigured($platform)) {
            throw new RuntimeException("Live OAuth is not configured for {$platform->label()}: set the {$platform->provider()} credentials in .env first.");
        }

        throw new RuntimeException("Live OAuth token exchange for {$platform->label()} is not implemented yet: no live OAuth app exists. Use sandbox mode until the app is approved.");
    }
}
