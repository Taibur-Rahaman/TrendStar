<?php

namespace App\Domain\Clipping;

use App\Domain\Social\MetaGraphSocialApiClient;
use App\Domain\Social\SocialApiClientResolver;
use App\Enums\SocialPlatform;
use App\Models\ClippingDeal;
use App\Models\SocialAccount;

/**
 * Resolve a clipping deal's pasted post link into post_platform +
 * external_video_id and persist both (G6 wiring shared by
 * submitPostLink, the nightly view refresh and the hold-check, so a
 * short link submitted before this existed — or one whose redirect
 * failed at submit time — is retried by the nightly paths instead of
 * staying unresolvable forever).
 *
 * Resolution order, first hit wins:
 *  1. canonical URL forms, offline (VideoUrlResolver);
 *  2. Facebook short links, by following the redirect server-side
 *     (FacebookShortLinkResolver, SSRF-hardened);
 *  3. `facebook.com/<numeric-page-id>/posts/<numeric-post-id>`, via
 *     the post's video attachment on Graph
 *     (MetaGraphSocialApiClient::resolvePostVideoId) — only when a
 *     client resolver was supplied AND it yields the real Meta
 *     client (Meta app configured; never the sandbox) AND the
 *     creator has a connected Facebook account whose Page token can
 *     read the post. A page-username or pfbid post link has no
 *     constructible Graph post ID and stays unresolved — documented,
 *     not guessed.
 *
 * Failure at every step leaves both columns NULL and the opaque
 * post_url untouched, exactly as before G6.
 */
final class ClippingPostLinkResolver
{
    public function __construct(
        private readonly ?SocialApiClientResolver $clients = null,
    ) {}

    /**
     * Could this deal's link ever resolve (already resolved, a
     * canonical video URL, a Facebook short link, or a Facebook post
     * URL)? The nightly services use this to keep their checked /
     * skipped counts meaning what they meant before G6: a deal whose
     * link is none of those (e.g. example.com) is not checked at all.
     */
    public function isCandidate(ClippingDeal $clipping): bool
    {
        if ($clipping->post_platform !== null && $clipping->external_video_id !== null) {
            return true;
        }

        $url = (string) $clipping->post_url;
        $urls = new VideoUrlResolver;

        return $urls->resolveVideo($url) !== null
            || $urls->isFacebookShortLink($url)
            || $urls->facebookPostReference($url) !== null;
    }

    /** Resolve + persist; true when platform + video ID are stored. */
    public function resolveAndPersist(ClippingDeal $clipping): bool
    {
        if ($clipping->post_platform !== null && $clipping->external_video_id !== null) {
            return true;
        }

        $resolved = $this->resolve((string) $clipping->post_url, (int) $clipping->deal->creator_user_id);

        if ($resolved === null) {
            return false;
        }

        $clipping->forceFill([
            'post_platform' => $resolved['platform'],
            'external_video_id' => $resolved['video_id'],
        ])->save();

        return true;
    }

    /**
     * Resolve a pasted link WITHOUT persisting anything. Steps 2-3 may
     * fetch over HTTP, so callers that write under a row lock (post-link
     * submit) resolve through here first, outside the lock, and store
     * the result inside it.
     *
     * @return array{platform: string, video_id: string}|null
     */
    public function resolve(string $url, int $creatorUserId): ?array
    {
        return (new FacebookShortLinkResolver)->resolveVideo($url)
            ?? $this->resolvePostAttachment($url, $creatorUserId);
    }

    /**
     * @return array{platform: string, video_id: string}|null
     */
    private function resolvePostAttachment(string $url, int $creatorUserId): ?array
    {
        $reference = (new VideoUrlResolver)->facebookPostReference($url);

        if ($reference === null || $reference['graph_post_id'] === null || $this->clients === null) {
            return null;
        }

        $client = $this->clients->forPlatform(SocialPlatform::Facebook);

        if (! $client instanceof MetaGraphSocialApiClient) {
            return null;
        }

        $account = SocialAccount::query()
            ->where('user_id', $creatorUserId)
            ->where('platform', SocialPlatform::Facebook)
            ->where('status', 'connected')
            ->first();

        if ($account === null) {
            return null;
        }

        $videoId = $client->resolvePostVideoId($account, $reference['graph_post_id']);

        return $videoId !== null
            ? ['platform' => 'facebook', 'video_id' => $videoId]
            : null;
    }
}
