<?php

namespace Tests\Unit;

use App\Domain\Clipping\VideoUrlResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Facebook view fetch (DESIGN.md §4 + §8.2): pure URL → platform + video
 * ID resolver. Every table row plus the documented null cases (short
 * links, /posts/<id>, non-video URLs) — no HTTP is ever made.
 */
class VideoUrlResolverTest extends TestCase
{
    private VideoUrlResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new VideoUrlResolver;
    }

    #[DataProvider('resolvableProvider')]
    public function test_resolves_known_video_url_forms(string $url, string $platform, string $videoId): void
    {
        $this->assertSame(['platform' => $platform, 'video_id' => $videoId], $this->resolver->resolveVideo($url));
    }

    public static function resolvableProvider(): array
    {
        return [
            'facebook reel' => ['https://www.facebook.com/reel/123456789012345/', 'facebook', '123456789012345'],
            'facebook reels plural' => ['https://facebook.com/reels/987654321/', 'facebook', '987654321'],
            'facebook reel no trailing slash' => ['https://www.facebook.com/reel/123456789012345', 'facebook', '123456789012345'],
            'facebook watch v param' => ['https://www.facebook.com/watch/?v=123456789012345', 'facebook', '123456789012345'],
            'facebook watch strips tracking params' => ['https://www.facebook.com/watch/?v=123456789012345&ref=sharing&fbclid=abc', 'facebook', '123456789012345'],
            'facebook page videos' => ['https://www.facebook.com/SomePage/videos/123456789012345/', 'facebook', '123456789012345'],
            'facebook m subdomain' => ['https://m.facebook.com/reel/123456789012345/', 'facebook', '123456789012345'],
            'instagram reel' => ['https://www.instagram.com/reel/CxYz123AbC/', 'instagram', 'CxYz123AbC'],
            'instagram post shortcode' => ['https://www.instagram.com/p/CxYz123AbC/', 'instagram', 'CxYz123AbC'],
            'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'youtube watch with extra params' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s&list=PL123', 'youtube', 'dQw4w9WgXcQ'],
            'youtube short link' => ['https://youtu.be/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'youtube short link with timestamp param' => ['https://youtu.be/dQw4w9WgXcQ?t=42', 'youtube', 'dQw4w9WgXcQ'],
            'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'youtube shorts trailing slash' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ/', 'youtube', 'dQw4w9WgXcQ'],
            'youtube embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'tiktok video' => ['https://www.tiktok.com/@someuser/video/7234567890123456789', 'tiktok', '7234567890123456789'],
            'tiktok video without www' => ['https://tiktok.com/@someuser/video/7234567890123456789', 'tiktok', '7234567890123456789'],
            'tiktok video with query params' => ['https://www.tiktok.com/@someuser/video/7234567890123456789?lang=en', 'tiktok', '7234567890123456789'],
        ];
    }

    #[DataProvider('unresolvableProvider')]
    public function test_returns_null_for_unresolvable_urls(string $url): void
    {
        $this->assertNull($this->resolver->resolveVideo($url));
    }

    public static function unresolvableProvider(): array
    {
        return [
            'fb.watch short link' => ['https://fb.watch/abc123XYZ/'],
            'facebook share reel short link' => ['https://www.facebook.com/share/r/abc123XYZ/'],
            'facebook share video short link' => ['https://www.facebook.com/share/v/abc123XYZ/'],
            'facebook posts id is not a video id' => ['https://www.facebook.com/SomePage/posts/123456789012345'],
            'facebook watch without v param' => ['https://www.facebook.com/watch/'],
            'facebook homepage' => ['https://www.facebook.com/'],
            'instagram profile' => ['https://www.instagram.com/someuser/'],
            'youtube channel' => ['https://www.youtube.com/@somechannel'],
            'tiktok profile' => ['https://www.tiktok.com/@someuser'],
            'tiktok vm short link (redirect must be followed first)' => ['https://vm.tiktok.com/ZM123abc/'],
            'generic non-video url' => ['https://example.com/post/1'],
            'empty string' => [''],
            'not a url' => ['just some text'],
            'lookalike host' => ['https://www.facebook.com.evil.example/reel/123456789012345/'],
        ];
    }

    // -- G6: short-link form + post reference (still pure, no HTTP) -------

    #[DataProvider('shortLinkProvider')]
    public function test_recognises_facebook_short_link_forms(string $url, bool $expected): void
    {
        $this->assertSame($expected, $this->resolver->isFacebookShortLink($url));
    }

    public static function shortLinkProvider(): array
    {
        return [
            'fb.watch' => ['https://fb.watch/abc123XYZ/', true],
            'fb.watch www' => ['https://www.fb.watch/abc123XYZ', true],
            'share reel' => ['https://www.facebook.com/share/r/abc123XYZ/', true],
            'share video m subdomain' => ['https://m.facebook.com/share/v/abc123XYZ/', true],
            'share unknown kind' => ['https://www.facebook.com/share/p/abc123XYZ/', false],
            'fb.watch nested path' => ['https://fb.watch/abc/def/', false],
            'fb.watch no code' => ['https://fb.watch/', false],
            'canonical reel is not a short link' => ['https://www.facebook.com/reel/123456789012345/', false],
            'lookalike host' => ['https://www.facebook.com.evil.example/share/r/abc123XYZ/', false],
            'other platform' => ['https://vm.tiktok.com/ZM123abc/', false],
        ];
    }

    public function test_post_reference_with_numeric_page_builds_graph_post_id(): void
    {
        $this->assertSame(
            ['page' => '111222333', 'post_id' => '444555666', 'graph_post_id' => '111222333_444555666'],
            $this->resolver->facebookPostReference('https://www.facebook.com/111222333/posts/444555666'),
        );
    }

    public function test_post_reference_with_page_username_has_no_graph_post_id(): void
    {
        // The common pasted form: a username cannot be turned into a
        // Graph post ID offline — null, not a guess.
        $this->assertSame(
            ['page' => 'SomePage', 'post_id' => '444555666', 'graph_post_id' => null],
            $this->resolver->facebookPostReference('https://www.facebook.com/SomePage/posts/444555666/'),
        );
    }

    public function test_post_reference_bare_posts_and_pfbid_forms(): void
    {
        $this->assertSame(
            ['page' => null, 'post_id' => '444555666', 'graph_post_id' => null],
            $this->resolver->facebookPostReference('https://www.facebook.com/posts/444555666'),
        );
        $this->assertSame(
            ['page' => 'SomePage', 'post_id' => 'pfbid0AbC123xYz', 'graph_post_id' => null],
            $this->resolver->facebookPostReference('https://www.facebook.com/SomePage/posts/pfbid0AbC123xYz'),
        );
    }

    #[DataProvider('notAPostProvider')]
    public function test_post_reference_returns_null_for_non_post_urls(string $url): void
    {
        $this->assertNull($this->resolver->facebookPostReference($url));
    }

    public static function notAPostProvider(): array
    {
        return [
            'reel' => ['https://www.facebook.com/reel/123456789012345/'],
            'share short link' => ['https://www.facebook.com/share/r/abc123XYZ/'],
            'page videos' => ['https://www.facebook.com/SomePage/videos/123456789012345/'],
            'lookalike host' => ['https://www.facebook.com.evil.example/SomePage/posts/444555666'],
            'generic url' => ['https://example.com/SomePage/posts/444555666'],
            'empty' => [''],
        ];
    }
}
