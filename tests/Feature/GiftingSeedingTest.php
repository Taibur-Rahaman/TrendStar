<?php

namespace Tests\Feature;

use App\Domain\LaneI\GiftingService;
use App\Domain\LaneI\SeederScoreService;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\GiftShipment;
use App\Models\SeederScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class GiftingSeedingTest extends TestCase
{
    use RefreshDatabase;

    private GiftingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GiftingService;
    }

    public function test_seed_creates_pending_shipment_with_no_cash_deal_or_escrow(): void
    {
        [$brand, $creator] = $this->users();

        $shipment = $this->service->seed($brand, $creator, 'Night Serum 30ml', 140_000);

        $this->assertSame('pending', $shipment->status);
        $this->assertSame('Night Serum 30ml', $shipment->product_name);
        $this->assertSame(0, Deal::count()); // product only: no deal, no escrow, no cash
        $this->assertSame(1, GiftShipment::where('creator_user_id', $creator->id)->count()); // one shipment row
    }

    public function test_full_legal_path_to_posted_requires_a_post_url(): void
    {
        [$brand, $creator] = $this->users();
        $shipment = $this->service->seed($brand, $creator, 'Night Serum 30ml');

        $shipment = $this->service->transition($shipment, 'shipped');
        $this->assertSame('shipped', $shipment->status);
        $this->assertNotNull($shipment->shipped_at);

        $shipment = $this->service->transition($shipment, 'received');
        $this->assertSame('received', $shipment->status);

        // Posted without a post URL is refused.
        try {
            $this->service->transition($shipment, 'posted');
            $this->fail('Posted without a URL should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame('received', $shipment->fresh()->status);
        }

        $shipment = $this->service->transition($shipment, 'posted', 'https://instagram.com/p/abc123');
        $this->assertSame('posted', $shipment->status);
        $this->assertSame('https://instagram.com/p/abc123', $shipment->post_url);
        $this->assertNotNull($shipment->posted_at);
    }

    public function test_illegal_transitions_are_refused(): void
    {
        [$brand, $creator] = $this->users();
        $shipment = $this->service->seed($brand, $creator, 'Night Serum 30ml');

        // Pending cannot jump straight to posted.
        $this->expectException(InvalidArgumentException::class);
        $this->service->transition($shipment, 'posted', 'https://instagram.com/p/abc123');
    }

    public function test_score_recomputes_from_current_status_on_every_transition(): void
    {
        [$brand, $creator] = $this->users();
        $shipment = $this->service->seed($brand, $creator, 'Night Serum 30ml');

        $this->assertScore($creator->id, 0, 0); // pending scores 0

        $shipment = $this->service->transition($shipment, 'shipped');
        $this->assertScore($creator->id, 1, 0);

        $shipment = $this->service->transition($shipment, 'received');
        $this->assertScore($creator->id, 3, 0); // current status only, not 1 + 3

        $shipment = $this->service->transition($shipment, 'posted', 'https://instagram.com/p/abc123');
        $this->assertScore($creator->id, 10, 1); // posted counts once, +10, one post

        // A lost shipment scores -5.
        $lost = $this->service->seed($brand, $creator, 'Day Cream 50ml');
        $lost = $this->service->transition($lost, 'shipped');
        $lost = $this->service->transition($lost, 'lost');
        $this->assertScore($creator->id, 5, 1); // 10 - 5
    }

    public function test_shortlist_needs_score_twenty_with_two_posts(): void
    {
        [$brand, $creator] = $this->users();

        // One posted seeding: score 10 — not shortlisted.
        $one = $this->service->seed($brand, $creator, 'Night Serum 30ml');
        $one = $this->service->transition($one, 'shipped');
        $one = $this->service->transition($one, 'received');
        $one = $this->service->transition($one, 'posted', 'https://instagram.com/p/one');
        $this->assertFalse(SeederScore::where('creator_user_id', $creator->id)->first()->shortlisted);

        // Second posted seeding: score 20 with 2 posts — shortlisted.
        $two = $this->service->seed($brand, $creator, 'Day Cream 50ml');
        $two = $this->service->transition($two, 'shipped');
        $two = $this->service->transition($two, 'received');
        $two = $this->service->transition($two, 'posted', 'https://instagram.com/p/two');
        $row = SeederScore::where('creator_user_id', $creator->id)->first();
        $this->assertSame(20, $row->score);
        $this->assertSame(2, $row->posts_count);
        $this->assertTrue($row->shortlisted);
        $this->assertTrue($row->meetsShortlistRule());

        // The shortlist query finds them.
        $this->assertSame(1, SeederScoreService::shortlisted()->count());
    }

    private function assertScore(int $creatorUserId, int $score, int $posts): void
    {
        $row = SeederScore::where('creator_user_id', $creatorUserId)->first();
        $this->assertNotNull($row);
        $this->assertSame($score, $row->score);
        $this->assertSame($posts, $row->posts_count);
    }

    /** @return array{0: User, 1: User} */
    private function users(): array
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);

        $profile = new BrandProfile(['company_name' => 'Lumen Skincare']);
        $profile->user()->associate($brand)->save();

        return [$brand, $creator];
    }
}
