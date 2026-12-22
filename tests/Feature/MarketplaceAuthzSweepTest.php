<?php

namespace Tests\Feature;

use App\Domain\Hiring\BulkHireService;
use App\Domain\LaneI\ChallengeService;
use App\Domain\Referral\ClaimService;
use App\Domain\Referral\SourceAttributionService;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\ChallengeEntry;
use App\Models\Deal;
use App\Models\ReferralClaim;
use App\Models\Retainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Marketplace write-route authorization sweep: self-dealing guards that
 * were missing where every sibling flow already had one (campaign apply,
 * UGC buy, gifting seed, live-session schedule, retainer create).
 */
class MarketplaceAuthzSweepTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email): User
    {
        return User::create(['name' => 'User '.$email, 'email' => $email, 'password' => 'secret123A']);
    }

    private function brandWithProfile(string $email = 'brand@example.com'): array
    {
        $brand = $this->user($email);
        $profile = new BrandProfile(['company_name' => 'Lumen Skincare']);
        $profile->user()->associate($brand)->save();

        return [$brand, $profile];
    }

    public function test_challenge_brand_cannot_enter_its_own_challenge(): void
    {
        [$brand] = $this->brandWithProfile();
        $creator = $this->user('creator@example.com');
        $pool = (new ChallengeService)->createPool($brand, [
            'hashtag' => '#WinterGlow',
            'theme' => 'Winter glow routine',
            'participant_limit' => 12,
            'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => now()->addDays(7)->toDateTimeString(),
        ]);

        // The pool's brand is refused over HTTP and at the service layer.
        $this->actingAs($brand)
            ->post(route('challenges.entries.store', $pool), ['video_url' => 'https://example.com/mine'])
            ->assertForbidden();
        $this->assertSame(0, ChallengeEntry::count());

        try {
            (new ChallengeService)->submitEntry($pool, $brand, 'https://example.com/mine');
            $this->fail('Brand entering its own challenge should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, ChallengeEntry::count());
        }

        // A real creator can still enter.
        $this->actingAs($creator)
            ->post(route('challenges.entries.store', $pool), ['video_url' => 'https://example.com/theirs'])
            ->assertRedirect();
        $this->assertSame(1, ChallengeEntry::count());
        $this->assertSame($creator->id, ChallengeEntry::first()->creator_user_id);
    }

    public function test_bulk_hire_cannot_include_the_campaign_owner_or_unknown_creators(): void
    {
        $brand = $this->user('brand@example.com');
        $creators = collect(range(1, 5))->map(fn ($i) => $this->user("c{$i}@example.com"));
        $campaign = new Campaign(['title' => 'Festival push', 'category' => 'food', 'status' => 'open']);
        $campaign->owner()->associate($brand)->save();

        // Bulk hire sits behind the first-deal source gate.
        app(SourceAttributionService::class)->record($brand, SourceAttributionService::CONTEXT_FIRST_DEAL, ['source' => 'google']);

        // Owner in the hire list: refused, no self-deal, flag untouched.
        $withOwner = $creators->take(4)->pluck('id')->push($brand->id)->all();
        $this->actingAs($brand)
            ->post(route('campaigns.bulk-hire.store', $campaign), [
                'creator_user_ids' => $withOwner,
                'amount_minor' => 200_000,
            ])
            ->assertSessionHasErrors('creator_user_ids');
        $this->assertSame(0, Deal::count());
        $this->assertFalse((bool) $campaign->fresh()->is_bulk_hire);

        // The service refuses the same list directly.
        try {
            (new BulkHireService)->hire($campaign, $withOwner, 200_000);
            $this->fail('Bulk-hiring the campaign owner should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Deal::count());
        }

        // An unknown creator id is a validation error, not a mid-loop FK
        // failure after earlier deals were created.
        $withUnknown = $creators->take(4)->pluck('id')->push(999_999)->all();
        $this->actingAs($brand)
            ->post(route('campaigns.bulk-hire.store', $campaign), [
                'creator_user_ids' => $withUnknown,
                'amount_minor' => 200_000,
            ])
            ->assertSessionHasErrors('creator_user_ids.4');
        $this->assertSame(0, Deal::count());

        // Five real creators still hire cleanly.
        $this->actingAs($brand)
            ->post(route('campaigns.bulk-hire.store', $campaign), [
                'creator_user_ids' => $creators->pluck('id')->all(),
                'amount_minor' => 200_000,
            ])
            ->assertRedirect(route('dashboard'));
        $this->assertSame(5, Deal::count());
        $this->assertSame(0, Deal::where('creator_user_id', $brand->id)->count());
    }

    public function test_brand_owner_cannot_claim_their_own_brand(): void
    {
        [$brand, $profile] = $this->brandWithProfile();
        $other = $this->user('friend@example.com');

        $this->actingAs($brand)
            ->post(route('referral.claims.store'), [
                'brand_profile_id' => $profile->id,
                'claimant_name' => $brand->name,
            ])
            ->assertForbidden();
        $this->assertSame(0, ReferralClaim::count());

        try {
            app(ClaimService::class)->submit($profile, $brand, ['claimant_name' => $brand->name]);
            $this->fail('Claiming your own brand should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, ReferralClaim::count());
        }

        // Someone else can still claim to have brought the brand here.
        $this->actingAs($other)
            ->post(route('referral.claims.store'), [
                'brand_profile_id' => $profile->id,
                'claimant_name' => $other->name,
            ])
            ->assertRedirect(route('referral.my-claims'));
        $this->assertSame(1, ReferralClaim::count());
        $this->assertSame($other->id, ReferralClaim::first()->claimant_user_id);
    }

    public function test_retainer_creator_must_exist_and_cannot_be_the_brand(): void
    {
        $brand = $this->user('brand@example.com');
        $creator = $this->user('creator@example.com');
        $payload = [
            'category' => 'beauty',
            'duration_months' => 3,
            'monthly_amount_minor' => 500_000,
        ];

        // Unknown creator: validation error, not an FK 500.
        $this->actingAs($brand)
            ->post(route('retainers.store'), $payload + ['creator_user_id' => 999_999])
            ->assertSessionHasErrors('creator_user_id');
        $this->assertSame(0, Retainer::count());

        // Self-retainer: the service guard now surfaces as a form error.
        $this->actingAs($brand)
            ->post(route('retainers.store'), $payload + ['creator_user_id' => $brand->id])
            ->assertSessionHasErrors('creator_user_id');
        $this->assertSame(0, Retainer::count());

        // A real creator still works.
        $this->actingAs($brand)
            ->post(route('retainers.store'), $payload + ['creator_user_id' => $creator->id])
            ->assertRedirect(route('dashboard'));
        $this->assertSame(1, Retainer::count());
    }
}
