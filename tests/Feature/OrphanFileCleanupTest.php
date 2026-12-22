<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\DealDeliverable;
use App\Models\PortfolioItem;
use App\Models\UgcListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Orphan-file sweep: a file stored before a DB write that then fails must
 * be cleaned up, and a replaced file must survive until the new path is
 * safely saved. Failures are injected with model-event listeners that
 * throw at the exact write step.
 */
class OrphanFileCleanupTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function brandPayload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Kiln & Co.',
            'category' => 'home',
            'contact_name' => 'Farhan Hossain',
            'contact_email' => 'hello@kiln.example.com',
        ], $overrides);
    }

    private function creatorPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Nusrat Jahan',
            'niches' => ['beauty'],
            'languages' => ['bangla'],
        ], $overrides);
    }

    public function test_failed_brand_logo_replacement_keeps_old_logo_and_removes_new_upload(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Farhan', 'farhan@example.com', Mode::Brand);
        $this->actingAs($user)->post('/brand/profile', $this->brandPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
        ]))->assertRedirect('/brand/profile');
        $old = BrandProfile::where('user_id', $user->id)->firstOrFail()->logo_path;
        Storage::disk('public')->assertExists($old);

        BrandProfile::saving(fn () => throw new RuntimeException('injected save failure'));
        $this->actingAs($user)->post('/brand/profile', $this->brandPayload([
            'logo' => UploadedFile::fake()->image('new-logo.png', 400, 400),
        ]))->assertStatus(500);

        // Row still points at the old logo, the old file still exists, and
        // the failed replacement upload was cleaned up (no orphan).
        $this->assertSame($old, BrandProfile::where('user_id', $user->id)->firstOrFail()->logo_path);
        $this->assertSame([$old], Storage::disk('public')->allFiles());
    }

    public function test_failed_creator_photo_replacement_keeps_old_photo_and_removes_new_upload(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Nusrat', 'nusrat@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload([
            'photo' => UploadedFile::fake()->image('me.jpg', 400, 400),
        ]))->assertRedirect('/creator/profile');
        $old = CreatorProfile::where('user_id', $user->id)->firstOrFail()->photo_path;
        Storage::disk('public')->assertExists($old);

        CreatorProfile::saving(fn () => throw new RuntimeException('injected save failure'));
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload([
            'photo' => UploadedFile::fake()->image('new-me.jpg', 400, 400),
        ]))->assertStatus(500);

        $this->assertSame($old, CreatorProfile::where('user_id', $user->id)->firstOrFail()->photo_path);
        $this->assertSame([$old], Storage::disk('public')->allFiles());
    }

    public function test_successful_brand_logo_replacement_deletes_old_logo(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Farhan', 'farhan2@example.com', Mode::Brand);
        $this->actingAs($user)->post('/brand/profile', $this->brandPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
        ]))->assertRedirect('/brand/profile');
        $old = BrandProfile::where('user_id', $user->id)->firstOrFail()->logo_path;

        $this->actingAs($user)->post('/brand/profile', $this->brandPayload([
            'logo' => UploadedFile::fake()->image('new-logo.png', 400, 400),
        ]))->assertRedirect('/brand/profile');

        $new = BrandProfile::where('user_id', $user->id)->firstOrFail()->logo_path;
        $this->assertNotSame($old, $new);
        $this->assertSame([$new], Storage::disk('public')->allFiles());
    }

    public function test_failed_portfolio_create_removes_stored_thumbnail(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Nusrat', 'nusrat2@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload())->assertRedirect('/creator/profile');

        PortfolioItem::creating(fn () => throw new RuntimeException('injected create failure'));
        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Reel',
            'media_url' => 'https://www.tiktok.com/@nusrat/video/1',
            'platform' => 'tiktok',
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 360, 640),
        ])->assertStatus(500);

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('portfolio_items', 0);
    }

    public function test_failed_portfolio_delete_keeps_row_and_thumbnail(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Nusrat', 'nusrat3@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload())->assertRedirect('/creator/profile');
        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Reel',
            'media_url' => 'https://www.tiktok.com/@nusrat/video/1',
            'platform' => 'tiktok',
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 360, 640),
        ])->assertRedirect();
        $item = PortfolioItem::firstOrFail();
        Storage::disk('public')->assertExists($item->thumbnail_path);

        PortfolioItem::deleting(fn () => throw new RuntimeException('injected delete failure'));
        $this->actingAs($user)->delete("/creator/profile/portfolio/{$item->id}")->assertStatus(500);

        $this->assertDatabaseHas('portfolio_items', ['id' => $item->id]);
        Storage::disk('public')->assertExists($item->thumbnail_path);
    }

    public function test_successful_portfolio_delete_removes_row_and_thumbnail(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Nusrat', 'nusrat4@example.com', Mode::Creator);
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload())->assertRedirect('/creator/profile');
        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Reel',
            'media_url' => 'https://www.tiktok.com/@nusrat/video/1',
            'platform' => 'tiktok',
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 360, 640),
        ])->assertRedirect();
        $item = PortfolioItem::firstOrFail();

        $this->actingAs($user)->delete("/creator/profile/portfolio/{$item->id}")->assertRedirect();

        $this->assertDatabaseCount('portfolio_items', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_failed_deal_draft_submission_removes_stored_draft_file(): void
    {
        Storage::fake('local');
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);
        $this->answerSource($creator, 'first_deal');

        DealDeliverable::saving(fn () => throw new RuntimeException('injected save failure'));
        $this->actingAs($creator)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
            'caption' => 'Tasty reel draft',
        ])->assertStatus(500);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failed_clipping_campaign_create_removes_stored_source_video(): void
    {
        Storage::fake('public');
        $brand = User::create(['name' => 'Brand', 'email' => 'clip-brand@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);

        Campaign::creating(fn () => throw new RuntimeException('injected create failure'));
        $this->actingAs($brand)->post('/clipping/campaigns', [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 12,
            'budget' => 10000,
            'video' => UploadedFile::fake()->create('source.mp4', 100, 'video/mp4'),
        ])->assertStatus(500);

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_failed_ugc_listing_create_removes_stored_video_and_thumbnail(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $creator = User::create(['name' => 'Creator', 'email' => 'ugc-creator@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        UgcListing::creating(fn () => throw new RuntimeException('injected create failure'));
        $this->actingAs($creator)->post('/ugc', [
            'title' => 'Test video',
            'description' => 'A ready-made food video.',
            'niche' => 'food',
            'duration_seconds' => 30,
            'video' => UploadedFile::fake()->create('video.mp4', 100, 'video/mp4'),
            'thumbnail' => UploadedFile::fake()->image('thumb.jpg', 360, 640),
            'price' => 1000,
            'exclusive_price' => 2500,
        ])->assertStatus(500);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('ugc_listings', 0);
    }
}
