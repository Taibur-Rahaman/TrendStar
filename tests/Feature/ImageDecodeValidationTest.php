<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\PortfolioItem;
use App\Models\UgcListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * An image that passes the mime/extension validation (finfo sniffs
 * image/png, getimagesize reads the IHDR header) but that GD cannot
 * decode (truncated/corrupt body) must come back as a validation error
 * on every WebpImage surface, not an uncaught RuntimeException (500).
 * The failed attempt must also leave nothing behind: no DB row, no
 * orphan file, and any existing image stays in place.
 */
class ImageDecodeValidationTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    /** PNG signature + IHDR chunk only: mime-valid, undecodable (no IDAT). */
    private function undecodablePng(string $name = 'broken.png'): UploadedFile
    {
        $ihdr = pack('NNCCCCC', 10, 10, 8, 2, 0, 0, 0);
        $bytes = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_brand_logo_undecodable_image_is_a_validation_error_not_a_500(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Brand', 'brand-decode@example.com', Mode::Brand);

        $this->actingAs($user)->post('/brand/profile', [
            'company_name' => 'Kiln & Co.',
            'category' => 'home',
            'contact_name' => 'Brand',
            'contact_email' => 'brand-decode@example.com',
            'logo' => $this->undecodablePng('logo.png'),
        ])->assertSessionHasErrors('logo');

        $this->assertSame(0, BrandProfile::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_creator_photo_undecodable_image_keeps_the_existing_photo(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Creator', 'creator-decode@example.com');
        $oldPath = 'creators/'.$user->id.'/old.webp';
        Storage::disk('public')->put($oldPath, 'old-photo-bytes');
        $profile = $user->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'photo_path' => $oldPath,
            'avatar_path' => $oldPath,
        ]);

        $this->actingAs($user)->post('/creator/profile', [
            'display_name' => 'Creator Renamed',
            'niches' => ['food'],
            'languages' => ['bangla'],
            'photo' => $this->undecodablePng('me.png'),
        ])->assertSessionHasErrors('photo');

        $this->assertSame($oldPath, $profile->fresh()->photo_path);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('public')->allFiles());
    }

    public function test_portfolio_thumbnail_undecodable_image_is_a_validation_error_in_the_portfolio_bag(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Creator', 'portfolio-decode@example.com');
        $user->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food']);

        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Best Reel',
            'media_url' => 'https://www.tiktok.com/@creator/video/1',
            'platform' => 'tiktok',
            'thumbnail' => $this->undecodablePng('thumb.png'),
        ])->assertSessionHasErrorsIn('portfolio', 'thumbnail');

        $this->assertSame(0, PortfolioItem::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_ugc_thumbnail_undecodable_image_leaves_no_listing_and_no_orphan_video(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = $this->makeUser('Creator', 'ugc-decode@example.com');
        $user->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food']);

        $this->actingAs($user)->post('/ugc', [
            'title' => 'Test video',
            'niche' => 'food',
            'video' => UploadedFile::fake()->create('video.mp4', 100, 'video/mp4'),
            'thumbnail' => $this->undecodablePng('thumb.png'),
            'price' => 1000,
        ])->assertSessionHasErrors('thumbnail');

        $this->assertSame(0, UgcListing::count());
        // listingData() stores the video before the thumbnail, so a
        // thumbnail failure after validation would orphan the video.
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_valid_image_still_uploads_as_webp(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Brand', 'brand-valid@example.com', Mode::Brand);

        $this->actingAs($user)->post('/brand/profile', [
            'company_name' => 'Kiln & Co.',
            'category' => 'home',
            'contact_name' => 'Brand',
            'contact_email' => 'brand-valid@example.com',
            'logo' => UploadedFile::fake()->image('logo.png', 800, 800),
        ])->assertSessionHasNoErrors()->assertRedirect('/brand/profile');

        $profile = BrandProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertStringEndsWith('.webp', $profile->logo_path);
        Storage::disk('public')->assertExists($profile->logo_path);
    }
}
