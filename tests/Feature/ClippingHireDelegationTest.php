<?php

namespace Tests\Feature;

use App\Domain\Deals\HireService;
use App\Domain\Hiring\BulkHireService;
use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\ClippingDeal;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * WS-5C §5.11: the campaign type determines the deal type.
 *
 * - Hiring a clipping applicant — even via the regular owner-page hire
 *   route — creates a clipping Deal (source=clipping) + ClippingDeal
 *   row, with no regular-deal extras (add-ons, milestones,
 *   deliverables). The regular hire route previously called HireService
 *   for every campaign, so a clipping applicant hired there silently
 *   got a regular deal with no ClippingDeal row.
 * - Hiring a regular applicant is unchanged.
 * - Add-ons on a clipping hire are rejected, not silently dropped: a
 *   clipping deal's amount is the campaign budget.
 * - Bulk hire on a clipping campaign is rejected: clipping applicants
 *   are hired one by one through the clipping flow.
 */
class ClippingHireDelegationTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    public function test_hiring_clipping_applicant_via_regular_route_creates_clipping_deal(): void
    {
        [$brand, $creator, $campaign, $application] = $this->clippingApplication();

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront'])
            ->assertRedirect();

        $this->assertSame(1, Deal::count());
        $deal = Deal::firstOrFail();
        $this->assertSame('clipping', $deal->source);
        $this->assertSame('awaiting_escrow', $deal->status);
        $this->assertSame((int) $campaign->fresh()->budget_max_minor, (int) $deal->amount_minor);
        $this->assertSame('hired', $application->fresh()->status);

        // A clipping deal carries no regular-deal extras.
        $this->assertSame(0, $deal->addons()->count());
        $this->assertSame(0, $deal->milestones()->count());
        $this->assertSame(0, $deal->deliverables()->count());
        $this->assertDatabaseHas('clipping_deals', ['deal_id' => $deal->id, 'campaign_id' => $campaign->id]);
    }

    public function test_hiring_regular_applicant_is_unchanged(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, 5000);
        $this->answerSource($brand, 'first_deal');

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront'])
            ->assertRedirect();

        $deal = Deal::firstOrFail();
        $this->assertNotSame('clipping', $deal->source);
        $this->assertSame(500000, $deal->amount_minor);
        $this->assertTrue($deal->deliverables()->exists());
        $this->assertSame(0, ClippingDeal::count());
    }

    public function test_addons_on_a_clipping_hire_are_rejected(): void
    {
        [$brand, $creator, $campaign, $application] = $this->clippingApplication();

        try {
            (new HireService)->hire($application, [['code' => 'rush']]);
            $this->fail('Expected an InvalidArgumentException for add-ons on a clipping hire.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Add-ons do not apply to clipping campaigns.', $e->getMessage());
        }

        $this->assertSame(0, Deal::count());
        $this->assertSame(0, ClippingDeal::count());
        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_bulk_hire_on_a_clipping_campaign_is_rejected(): void
    {
        [$brand, $creator, $campaign, $application] = $this->clippingApplication();
        $creators = collect(range(1, 5))->map(fn ($i) => User::create([
            'name' => "Creator {$i}", 'email' => "bulk-c{$i}-".uniqid().'@example.com', 'password' => 'secret123A',
        ]));

        try {
            (new BulkHireService)->hire($campaign, $creators->pluck('id')->all(), 200_000);
            $this->fail('Expected an InvalidArgumentException for bulk hire on a clipping campaign.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Bulk hire does not apply to clipping campaigns', $e->getMessage());
        }

        $this->assertSame(0, Deal::count());
        $this->assertFalse((bool) $campaign->fresh()->is_bulk_hire);
    }

    /** Brand + verified creator + open clipping campaign + one application. */
    private function clippingApplication(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $creator = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create([
            'display_name' => 'Creator',
            'category' => 'food',
            'verification' => 'bio_code',
        ]);

        $this->actingAs($brand)->post('/clipping/campaigns', [
            'title' => 'Clip this',
            'brief' => 'Post our food video.',
            'category' => 'food',
            'rate_per_1000' => 12,
            'budget' => 10000,
            'video_url' => 'https://example.com/video.mp4',
        ])->assertRedirect();
        $campaign = Campaign::where('title', 'Clip this')->firstOrFail();

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();

        // The hire route sits behind the first-deal gate.
        $this->answerSource($brand, 'first_deal');

        return [$brand, $creator, $campaign, $application];
    }
}
