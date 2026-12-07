<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\CreatorPrivateDetail;
use App\Models\CreatorProfile;
use App\Models\PayoutMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 6: creator + brand profile create/edit flows and the public creator profile. */
class ProfileFlowTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function creatorPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Nusrat Jahan',
            'nickname' => 'Nush',
            'bio' => 'Skincare routines for humid weather.',
            'city' => 'Dhaka',
            'niches' => ['beauty', 'fashion'],
            'languages' => ['bangla', 'english'],
            'handles' => ['instagram' => '@nusrat.glow', 'facebook' => 'nusratglow', 'tiktok' => '', 'youtube' => ''],
            'followers_count' => 84000,
            'avg_views_last_10' => 142000,
            'engagement_rate' => '6.8',
            'audience_age_range' => '18-24',
            'audience_locations' => 'Dhaka, Chattogram',
            'available_for_work' => '1',
        ], $overrides);
    }

    public function test_creator_creates_then_edits_profile_and_public_page_shows_fields_but_hides_private_details(): void
    {
        Storage::fake('public');
        $user = User::create(['name' => 'Nusrat Jahan', 'email' => 'nusrat.private@example.com', 'phone' => '+8801712345678', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);

        // Create
        $this->actingAs($user)->get('/creator/profile')->assertOk()->assertSee('Create your creator profile');
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload([
            'photo' => UploadedFile::fake()->image('me.jpg', 1600, 1600),
        ]))->assertRedirect('/creator/profile');

        $profile = CreatorProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('beauty', $profile->category);
        $this->assertSame(['beauty', 'fashion'], $profile->niches);
        $this->assertSame(['facebook' => '@nusratglow', 'instagram' => '@nusrat.glow'], $profile->social_handles);
        $this->assertSame(['facebook', 'instagram'], $profile->platforms);
        $this->assertSame(142000, (int) $profile->avg_views_last_10);
        $this->assertSame(142000, (int) $profile->avg_views);
        $this->assertSame(680, (int) $profile->engagement_rate_bps);
        $this->assertSame(['Dhaka', 'Chattogram'], $profile->audience_locations);

        // Photo stored as WebP
        $this->assertStringEndsWith('.webp', $profile->photo_path);
        Storage::disk('public')->assertExists($profile->photo_path);
        $bytes = Storage::disk('public')->get($profile->photo_path);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));

        // Edit (same form, same route) keeps one row
        $this->actingAs($user)->get('/creator/profile')->assertOk()->assertSee('Edit your profile')->assertSee('Nusrat Jahan');
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload(['bio' => 'Updated bio for brands.', 'nickname' => 'Nushi']))
            ->assertRedirect('/creator/profile');
        $this->assertSame(1, CreatorProfile::where('user_id', $user->id)->count());
        $this->assertSame('Updated bio for brands.', $profile->fresh()->bio);
        $this->assertSame($profile->photo_path, $profile->fresh()->photo_path, 'Photo kept when none is uploaded');

        // Private details that must never reach the public page
        $private = new CreatorPrivateDetail(['payout_phone' => '+8801899887766', 'verification_document_path' => 'private/docs/nid-front.jpg']);
        $private->creator_profile_id = $profile->id;
        $private->save();
        $method = new PayoutMethod(['type' => 'bkash', 'account_ref' => '01811223344', 'account_ref_hash' => PayoutMethod::hashFor('bkash', '01811223344'), 'is_default' => true]);
        $method->user_id = $user->id;
        $method->save();

        $page = $this->get("/creators/{$profile->id}")->assertOk()
            ->assertSee('Nusrat Jahan')->assertSee('Nushi')->assertSee('Updated bio for brands.')
            ->assertSee('@nusrat.glow')->assertSee('84K')->assertSee('142K')->assertSee('6.8%')
            ->assertSee('18-24')->assertSee('Dhaka, Chattogram')->assertSee('Bangla')
            ->assertSee('TrendScore')->assertSee('Completed deals')->assertSee('Rating')
            ->getContent();

        foreach (['nusrat.private@example.com', '+8801712345678', '01712345678', '+8801899887766', '01811223344', 'nid-front'] as $secret) {
            $this->assertStringNotContainsString($secret, $page, "Private value [{$secret}] leaked onto the public profile");
        }
        $this->assertStringNotContainsStringIgnoringCase('referral', $page);
        $this->assertStringNotContainsStringIgnoringCase('commission', $page);
    }

    public function test_rate_card_services_portfolio_and_availability_show_on_public_profile(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Raisa Karim', 'raisa@example.com');
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload(['display_name' => 'Raisa Karim', 'niches' => ['food']]));
        $profile = $user->creatorProfile()->firstOrFail();

        $this->actingAs($user)->post('/creator/profile/packages', [
            'title' => 'Dedicated Reel',
            'bundle_price' => 9000,
            'items' => [['deliverable_type' => 'reel', 'platform' => 'instagram', 'quantity' => 1], ['deliverable_type' => 'story', 'platform' => 'instagram', 'quantity' => 3]],
        ])->assertRedirect();
        $this->actingAs($user)->post('/creator/profile/services', [
            'title' => 'Store visit live review',
            'description' => 'I visit your shop and review it live.',
            'platform' => 'facebook',
            'deliverables' => '1 live session, 2 Stories',
            'delivery_days' => 3,
            'revisions_included' => 2,
            'price' => 7500,
            'pricing_mode' => 'starting_from',
        ])->assertRedirect();
        $this->actingAs($user)->post('/creator/profile/portfolio', [
            'title' => 'Slow-cooked beef',
            'media_url' => 'https://www.instagram.com/reel/abc123/',
            'platform' => 'instagram',
            'views' => 210000,
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 720, 1280),
        ])->assertRedirect();
        $this->actingAs($user)->post('/creator/profile/availability', [
            'from' => today()->addDays(2)->toDateString(),
            'to' => today()->addDays(4)->toDateString(),
            'status' => 'busy',
        ])->assertRedirect();

        $this->assertSame(1, $profile->creatorPackages()->count());
        $this->assertSame(2, $profile->creatorPackages()->first()->creatorPackageItems()->count());
        $this->assertSame(3, $profile->availability()->count());
        $item = $profile->portfolioItems()->firstOrFail();
        $this->assertStringEndsWith('.webp', $item->thumbnail_path);
        $this->assertSame(750000, (int) $profile->fresh()->starting_rate_minor, 'Cards show the cheapest live price');

        // Same range again updates instead of duplicating (unique per date)
        $this->actingAs($user)->post('/creator/profile/availability', ['from' => today()->addDays(2)->toDateString(), 'status' => 'available'])->assertRedirect();
        $this->assertSame(3, $profile->availability()->count());

        $this->get("/creators/{$profile->id}")->assertOk()
            ->assertSee('Dedicated Reel')->assertSee('BDT 9,000')->assertSee('3 × Story on Instagram')
            ->assertSee('Store visit live review')->assertSee('From BDT 7,500')->assertSee('Delivered in 3 days')
            ->assertSee('Slow-cooked beef')->assertSee('https://www.instagram.com/reel/abc123/')
            ->assertSee('Next 30 days');

        // Paused services disappear from the public page
        $service = $profile->customServices()->firstOrFail();
        $this->actingAs($user)->patch("/creator/profile/services/{$service->id}")->assertRedirect();
        $this->get("/creators/{$profile->id}")->assertDontSee('Store visit live review');
    }

    public function test_creator_cannot_touch_another_creators_items(): void
    {
        $owner = $this->makeUser('Owner', 'owner@example.com');
        $other = $this->makeUser('Other', 'other@example.com');
        $this->actingAs($owner)->post('/creator/profile', $this->creatorPayload(['display_name' => 'Owner']));
        $this->actingAs($other)->post('/creator/profile', $this->creatorPayload(['display_name' => 'Other']));
        $this->actingAs($owner)->post('/creator/profile/packages', ['title' => 'Reel', 'bundle_price' => 5000, 'items' => [['deliverable_type' => 'reel', 'platform' => 'facebook', 'quantity' => 1]]]);
        $package = $owner->creatorProfile()->first()->creatorPackages()->firstOrFail();

        $this->actingAs($other)->delete("/creator/profile/packages/{$package->id}")->assertNotFound();
        $this->assertNotNull($package->fresh());
    }

    public function test_portfolio_is_capped_at_five_reels(): void
    {
        $user = $this->makeUser('Arif', 'arif@example.com');
        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload(['display_name' => 'Arif']));

        foreach (range(1, 6) as $n) {
            $this->actingAs($user)->post('/creator/profile/portfolio', ['title' => "Reel {$n}", 'media_url' => "https://www.tiktok.com/@arif/video/{$n}", 'platform' => 'tiktok']);
        }

        $this->assertSame(5, $user->creatorProfile()->first()->portfolioItems()->count());
    }

    public function test_creator_profile_validation(): void
    {
        $user = $this->makeUser('V', 'v@example.com');

        $this->actingAs($user)->post('/creator/profile', $this->creatorPayload([
            'niches' => ['not-a-niche'],
            'handles' => ['instagram' => 'https://instagram.com/someone'],
            'engagement_rate' => '140',
        ]))->assertSessionHasErrors(['niches.0', 'handles.instagram', 'engagement_rate']);

        $this->assertNull($user->creatorProfile()->first());
    }

    public function test_brand_creates_then_edits_brand_profile(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('Farhan Hossain', 'farhan@example.com', Mode::Brand);

        $this->actingAs($user)->get('/brand/profile')->assertOk()->assertSee('Create your brand profile');
        $this->actingAs($user)->post('/brand/profile', [
            'company_name' => 'Kiln & Co.',
            'category' => 'home',
            'industry' => 'Kitchenware',
            'website' => 'https://kiln.example.com',
            'about' => 'Clay cookware made in Bogura.',
            'contact_name' => 'Farhan Hossain',
            'contact_email' => 'Hello@Kiln.example.com',
            'contact_phone' => '01712-000111',
            'billing_name' => 'Kiln and Co. Ltd',
            'billing_address' => 'House 12, Road 4, Dhanmondi, Dhaka',
            'billing_tax_id' => 'BIN-000123',
            'logo' => UploadedFile::fake()->image('logo.png', 800, 800),
        ])->assertRedirect('/brand/profile');

        $profile = BrandProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Kiln & Co.', $profile->company_name);
        $this->assertSame('hello@kiln.example.com', $profile->contact_email);
        $this->assertSame('+8801712000111', $profile->contact_phone);
        $this->assertSame('BIN-000123', $profile->billing_tax_id);
        $this->assertStringEndsWith('.webp', $profile->logo_path);

        $this->actingAs($user)->post('/brand/profile', [
            'company_name' => 'Kiln & Co. Ltd',
            'category' => 'home',
            'contact_name' => 'Farhan Hossain',
            'contact_email' => 'hello@kiln.example.com',
        ])->assertRedirect('/brand/profile');

        $this->assertSame(1, BrandProfile::where('user_id', $user->id)->count());
        $this->assertSame('Kiln & Co. Ltd', $profile->fresh()->company_name);
        $this->assertSame($profile->logo_path, $profile->fresh()->logo_path);
        $this->actingAs($user)->get('/brand/profile')->assertOk()->assertSee('Edit your brand profile')->assertSee('Kiln &amp; Co. Ltd', false);
    }

    public function test_brand_profile_needs_a_contact_channel(): void
    {
        $user = $this->makeUser('B', 'b@example.com', Mode::Brand);

        $this->actingAs($user)->post('/brand/profile', ['company_name' => 'X', 'category' => 'tech', 'contact_name' => 'B'])
            ->assertSessionHasErrors(['contact_email', 'contact_phone']);
        $this->actingAs($user)->post('/brand/profile', ['company_name' => 'X', 'category' => 'tech', 'contact_name' => 'B', 'contact_phone' => '123'])
            ->assertSessionHasErrors('contact_phone');
        $this->assertNull($user->brandProfile()->first());
    }
}
