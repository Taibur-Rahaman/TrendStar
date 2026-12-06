<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;

/**
 * Sandbox-only fixture client. Deterministic totals per account so the
 * nightly snapshot job and its tests behave the same every run.
 * Never bound in production (see AppServiceProvider).
 */
final class SandboxSocialApiClient implements SocialApiClient
{
    public function totalsFor(SocialAccount $account): array
    {
        $seed = ($account->id ?? 1) * 137 + strlen($account->platform->value) * 53;

        return [
            'followers' => 1_000 + $seed,
            'views_prev_30d' => 10_000 + $seed * 10,
            'avg_view' => 500 + $seed,
            'engagement_rate' => 4.25,
        ];
    }
}
