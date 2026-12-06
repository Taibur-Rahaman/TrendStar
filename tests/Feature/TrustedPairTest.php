<?php

namespace Tests\Feature;

use App\Domain\Hiring\TrustedPairService;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\DealDeliverable;
use App\Models\TrustedPair;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedPairTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pair_becomes_trusted_after_two_successful_deals(): void
    {
        [$brand, $creator] = $this->users();
        $service = new TrustedPairService;
        $deal = $this->deal($brand, $creator, 'TS-20418');

        $this->assertFalse($service->isTrusted($brand->id, $creator->id));

        $pair = $service->recordSuccessfulDeal($deal);
        $this->assertSame(1, $pair->successful_deals);
        $this->assertNull($pair->trusted_at);
        $this->assertFalse($service->isTrusted($brand->id, $creator->id));

        $pair = $service->recordSuccessfulDeal($deal);
        $this->assertSame(2, $pair->successful_deals);
        $this->assertNotNull($pair->trusted_at);
        $this->assertTrue($service->isTrusted($brand->id, $creator->id));
        $this->assertTrue($pair->isTrusted());

        // My Creators lists trusted pairs first.
        $other = User::create(['name' => 'Other', 'email' => 'o@example.com', 'password' => 'secret123A']);
        $service->recordSuccessfulDeal($this->deal($brand, $other, 'TS-20419'));
        $listed = $service->forBrand($brand->id);

        $this->assertSame([$creator->id, $other->id], $listed->pluck('creator_user_id')->all());
    }

    public function test_rebook_clones_the_old_brief_in_one_tap(): void
    {
        [$brand, $creator] = $this->users();
        $campaign = new Campaign(['title' => 'Launch', 'category' => 'beauty', 'status' => 'open']);
        $campaign->owner()->associate($brand)->save();
        $old = Deal::create([
            'reference' => 'TS-20418', 'campaign_id' => $campaign->id,
            'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Festival Reel', 'amount_minor' => 300_000, 'status' => 'in_hold',
        ]);
        DealDeliverable::create(['deal_id' => $old->id, 'title' => '1 Reel', 'status' => 'approved']);
        DealDeliverable::create(['deal_id' => $old->id, 'title' => '3 Stories', 'status' => 'approved']);

        $pair = TrustedPair::create(['brand_user_id' => $brand->id, 'creator_user_id' => $creator->id, 'successful_deals' => 2, 'trusted_at' => now()]);

        $this->actingAs($brand)->get(route('my-creators.index'))->assertOk()->assertSee('My Creators')->assertSee('Trusted');

        $response = $this->actingAs($brand)->post(route('my-creators.rebook', $pair));

        $response->assertRedirect(route('dashboard'));
        $new = Deal::where('source', 'rebook')->first();

        $this->assertNotNull($new);
        $this->assertNotSame($old->reference, $new->reference);
        $this->assertSame('Festival Reel', $new->title);
        $this->assertSame(300_000, $new->amount_minor);
        $this->assertSame($campaign->id, $new->campaign_id);
        $this->assertSame('awaiting_escrow', $new->status);
        $this->assertSame('rebook', $new->source);
        $this->assertSame(['1 Reel', '3 Stories'], $new->deliverables()->orderBy('id')->pluck('title')->all());
        $this->assertSame(2, Deal::count());
    }

    /** @return array{User, User} */
    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }

    private function deal(User $brand, User $creator, string $reference): Deal
    {
        return Deal::create([
            'reference' => $reference,
            'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 100_000,
        ]);
    }
}
