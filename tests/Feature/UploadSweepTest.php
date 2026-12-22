<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\UgcListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Upload sweep: the UGC thumbnail was the one image upload that bypassed
 * WebpImage (bare 'image' rule allows SVG; raw store() kept EXIF on the
 * public disk), the deal draft relied on the default disk instead of
 * pinning the private one, and the creator card built its photo URL from
 * the default disk instead of the public disk the photo lives on.
 */
class UploadSweepTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_ugc_thumbnail_rejects_svg_and_gif(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $creator = $this->creator();

        $svg = UploadedFile::fake()->createWithContent(
            'thumb.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        $this->actingAs($creator)->post('/ugc', $this->listingPayload(['thumbnail' => $svg]))
            ->assertSessionHasErrors('thumbnail');

        $gif = UploadedFile::fake()->image('thumb.gif', 100, 100);
        $this->actingAs($creator)->post('/ugc', $this->listingPayload(['thumbnail' => $gif]))
            ->assertSessionHasErrors('thumbnail');

        $this->assertDatabaseCount('ugc_listings', 0);
    }

    public function test_ugc_thumbnail_is_reencoded_to_webp_on_the_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $creator = $this->creator();

        $this->actingAs($creator)->post('/ugc', $this->listingPayload())
            ->assertRedirect();

        $listing = UgcListing::firstOrFail();
        $this->assertNotNull($listing->thumbnail_path);
        $this->assertStringStartsWith('ugc/thumbnails/', $listing->thumbnail_path);
        $this->assertStringEndsWith('.webp', $listing->thumbnail_path);
        Storage::disk('public')->assertExists($listing->thumbnail_path);
        // Re-encoded bytes, not the uploaded JPEG.
        $bytes = Storage::disk('public')->get($listing->thumbnail_path);
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes));
        // The video itself stays private.
        Storage::disk('local')->assertExists($listing->video_path);
        Storage::disk('public')->assertMissing($listing->video_path);
    }

    public function test_deal_draft_lands_on_the_private_disk_even_if_the_default_disk_is_public(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);
        $this->answerSource($creator, 'first_deal');

        $this->actingAs($creator)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
            'caption' => 'Tasty reel draft',
        ])->assertRedirect();

        $path = $deal->deliverables()->latest('id')->firstOrFail()->file_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_creator_card_photo_url_uses_the_public_disk_not_the_default(): void
    {
        config(['filesystems.default' => 'local']);

        $user = User::create(['name' => 'Creator', 'email' => 'card@example.com', 'password' => 'secret123A']);
        $profile = $user->creatorProfile()->create([
            'display_name' => 'Card Creator',
            'category' => 'food',
            'photo_path' => 'creators/'.$user->id.'/photo.webp',
        ]);

        $html = Blade::render('<x-creator-card :creator="$creator" />', ['creator' => $profile->fresh()]);

        // Public disk URL is APP_URL-based; the default (local) disk would
        // produce a bare /storage/... path.
        $this->assertStringContainsString(
            rtrim(config('app.url'), '/').'/storage/creators/'.$user->id.'/photo.webp',
            $html
        );
    }

    private function creator(): User
    {
        $user = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $user->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        return $user;
    }

    private function listingPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Test video',
            'description' => 'A ready-made food video.',
            'niche' => 'food',
            'duration_seconds' => 30,
            'video' => UploadedFile::fake()->create('video.mp4', 100, 'video/mp4'),
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 720, 1280),
            'price' => 1000,
            'exclusive_price' => 2500,
        ], $overrides);
    }
}
