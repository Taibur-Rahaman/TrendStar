<?php

namespace Tests\Feature;

use App\Domain\Ugc\UgcPurchaseService;
use App\Models\Deal;
use App\Models\UgcLicense;
use App\Models\UgcListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UgcLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_can_upload_a_video(): void
    {
        Storage::fake('public');
        $creator = $this->creator();

        $this->actingAs($creator)->post('/ugc', $this->listingPayload())
            ->assertRedirect();

        $listing = UgcListing::firstOrFail();
        $this->assertSame('Test video', $listing->title);
        $this->assertSame('active', $listing->status);
        $this->assertSame(100_000, (int) $listing->nonexclusive_price_minor);
        $this->assertSame(250_000, (int) $listing->exclusive_price_minor);
        Storage::disk('public')->assertExists($listing->video_path);
    }

    public function test_exclusive_price_must_be_at_least_the_non_exclusive_price(): void
    {
        Storage::fake('public');
        $creator = $this->creator();

        $this->actingAs($creator)->post('/ugc', $this->listingPayload(['exclusive_price' => 500]))
            ->assertSessionHasErrors('exclusive_price');

        $this->assertDatabaseCount('ugc_listings', 0);
    }

    public function test_browse_hides_sold_exclusive_listings_and_search_finds_by_title(): void
    {
        [$creator, $brand] = [$this->creator(), $this->brand()];
        $sold = $this->makeListing($creator, ['title' => 'Sold food video']);
        app(UgcPurchaseService::class)->buy($sold, $brand, 'exclusive');
        $live = $this->makeListing($creator, ['title' => 'Fresh food video']);

        $this->get('/ugc')->assertOk()
            ->assertSee($live->title)
            ->assertDontSee($sold->title);

        $this->get('/ugc?q=Fresh')->assertOk()
            ->assertSee('Fresh food video');
    }

    public function test_non_exclusive_buy_creates_licence_and_download_for_the_buying_brand(): void
    {
        Storage::fake('public');
        [$creator, $brand, $other] = [$this->creator(), $this->brand(), $this->brand()];
        $listing = $this->makeListing($creator);
        Storage::disk('public')->put($listing->video_path, 'fake-video-bytes');

        $this->actingAs($brand)->post("/ugc/{$listing->id}/buy", ['license_type' => 'non_exclusive'])
            ->assertRedirect();

        $license = UgcLicense::firstOrFail();
        $this->assertSame('non_exclusive', $license->license_type);
        $this->assertNotNull($license->file_delivered_at);
        $this->assertNotNull($license->download_url);
        $this->assertSame('active', $listing->fresh()->status); // non-exclusive: listing stays open

        $deal = Deal::findOrFail($license->deal_id);
        $this->assertSame('ugc_purchase', $deal->source);
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(100_000, (int) $deal->amount_minor);
        $this->assertSame(30_000, (int) $deal->platform_cut_minor);
        $this->assertSame(0, (int) $deal->cashback_minor); // creator's 1st deal of the month
        $this->assertSame(70_000, (int) $deal->creator_net_minor);

        // Only the buying brand can download.
        $this->actingAs($brand)->get("/ugc/licenses/{$license->id}/download")->assertOk();
        $this->actingAs($other)->get("/ugc/licenses/{$license->id}/download")->assertForbidden();
    }

    public function test_exclusive_buy_closes_the_listing(): void
    {
        [$creator, $brand, $second] = [$this->creator(), $this->brand(), $this->brand()];
        $listing = $this->makeListing($creator);

        $this->actingAs($brand)->post("/ugc/{$listing->id}/buy", ['license_type' => 'exclusive'])
            ->assertRedirect();

        $this->assertSame('sold', $listing->fresh()->status);

        // A second brand cannot buy the sold listing.
        $this->actingAs($second)->post("/ugc/{$listing->id}/buy", ['license_type' => 'exclusive'])
            ->assertForbidden();
    }

    public function test_creator_cannot_buy_their_own_listing(): void
    {
        $creator = $this->creator();
        $listing = $this->makeListing($creator);

        $this->actingAs($creator)->post("/ugc/{$listing->id}/buy", ['license_type' => 'non_exclusive'])
            ->assertForbidden();

        $this->assertDatabaseCount('ugc_licenses', 0);
    }

    public function test_ten_percent_cashback_on_the_second_sale_of_the_month(): void
    {
        [$creator, $brand] = [$this->creator(), $this->brand()];

        // Creator's 1st completed deal of the month already exists.
        Deal::create([
            'reference' => 'TS-PRIOR1',
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'title' => 'Prior deal',
            'amount_minor' => 50_000,
            'status' => 'in_hold',
            'approved_at' => now(),
        ]);

        $listing = $this->makeListing($creator);
        $this->actingAs($brand)->post("/ugc/{$listing->id}/buy", ['license_type' => 'non_exclusive'])
            ->assertRedirect();

        $deal = Deal::where('source', 'ugc_purchase')->firstOrFail();
        // BDT 1,000 sale: 30% cut = 300, 10% cashback from the 2nd deal = 100, net = 800.
        $this->assertSame(100_000, (int) $deal->amount_minor);
        $this->assertSame(30_000, (int) $deal->platform_cut_minor);
        $this->assertSame(10_000, (int) $deal->cashback_minor);
        $this->assertSame(80_000, (int) $deal->creator_net_minor);
    }

    public function test_payout_releases_after_the_seven_day_hold(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
        [$creator, $brand] = [$this->creator(), $this->brand()];
        $listing = $this->makeListing($creator);

        $this->actingAs($brand)->post("/ugc/{$listing->id}/buy", ['license_type' => 'non_exclusive'])
            ->assertRedirect();

        $deal = Deal::where('source', 'ugc_purchase')->firstOrFail();
        $this->assertSame('in_hold', $deal->status);
        $this->assertEquals(CarbonImmutable::parse('2026-12-13 10:00:00'), $deal->payout_release_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
        $this->artisan('payouts:release-due')->assertExitCode(0);

        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    // -- helpers ----------------------------------------------------------

    private function brand(): User
    {
        return User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A']);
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
            // Fake image via create(), not image(): the static PHP has no GD.
            'thumbnail' => UploadedFile::fake()->create('thumb.jpg', 10, 'image/jpeg'),
            'price' => 1000,
            'exclusive_price' => 2500,
        ], $overrides);
    }

    private function makeListing(User $creator, array $overrides = []): UgcListing
    {
        return $creator->ugcListings()->create(array_merge([
            'title' => 'Test video',
            'description' => 'A ready-made food video.',
            'niche' => 'food',
            'duration_seconds' => 30,
            'video_path' => 'ugc/videos/test.mp4',
            'currency' => 'BDT',
            'nonexclusive_price_minor' => 100_000,
            'exclusive_price_minor' => 250_000,
        ], $overrides));
    }
}
