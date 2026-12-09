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
 * Sandbox token exchange works end-to-end until the Meta / Google /
 * TikTok apps exist. The live exchange deliberately throws until the
 * provider credentials are set, and is not implemented beyond that:
 * no live OAuth app exists yet, so no live token is ever fetched.
 */
final class OAuthConnectService
{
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
        ]);

        return $base.'?'.$query;
    }

    /**
     * Handle the provider callback. Validates the CSRF state, then
     * exchanges the code for a token (sandbox fixture until live apps exist).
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
