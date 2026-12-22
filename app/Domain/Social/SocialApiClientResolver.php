<?php

namespace App\Domain\Social;

use App\Enums\SocialPlatform;

/**
 * Per-platform SocialApiClient resolution for the per-video refresh
 * (WS-1). The generic SocialApiClient binding in AppServiceProvider
 * stays Meta-gated for the nightly account totals
 * (NightlySnapshotService); per-video fetching needs one client per
 * platform, each gated on its own config, because the platforms
 * authenticate differently:
 *
 *  - sandbox on → the deterministic SandboxSocialApiClient for every
 *    platform (tests + local dev; never production);
 *  - facebook → MetaGraphSocialApiClient, only once a Meta app exists
 *    (META_APP_ID + META_APP_SECRET); null otherwise;
 *  - instagram → InstagramSocialApiClient, always available in live
 *    mode (PLAN.md §5.3): creator-connected insights (§5.3b) need no
 *    project-level config — the creator's Page token comes from their
 *    connected SocialAccount, exactly like TikTok — and the composite
 *    falls back to Business Discovery (§5.3a) once TrendStar's own IG
 *    account is configured, then to the pre-§5.3 MetaGraph fallback
 *    when only a Meta app exists. With none of those it no-ops to
 *    not_configured / null and makes no HTTP request;
 *  - youtube → YoutubeApiClient, only once YOUTUBE_API_KEY is set;
 *    null otherwise;
 *  - tiktok → TikTokDisplayApiClient, always available in live mode:
 *    it needs no project-level config (the creator's user access token
 *    comes from their connected SocialAccount) and no-ops to null
 *    without one.
 *
 * A null return means "this platform is not configured" — the refresh
 * service skips those deals silently instead of crashing the nightly
 * command. The $overrides map is a test seam: pass an explicit client
 * (or null) per platform value and config is ignored.
 */
final class SocialApiClientResolver
{
    /** @param array<string, SocialApiClient|null>|null $overrides keyed by SocialPlatform value */
    public function __construct(private readonly ?array $overrides = null) {}

    public function forPlatform(SocialPlatform $platform): ?SocialApiClient
    {
        if ($this->overrides !== null) {
            return $this->overrides[$platform->value] ?? null;
        }

        if ((bool) config('trendstar.social.sandbox', false)) {
            return new SandboxSocialApiClient;
        }

        return match ($platform) {
            SocialPlatform::Facebook => (config('services.meta.client_id') && config('services.meta.client_secret'))
                ? new MetaGraphSocialApiClient
                : null,
            SocialPlatform::Instagram => new InstagramSocialApiClient,
            SocialPlatform::Youtube => config('services.youtube.api_key')
                ? new YoutubeApiClient
                : null,
            SocialPlatform::Tiktok => new TikTokDisplayApiClient,
        };
    }
}
