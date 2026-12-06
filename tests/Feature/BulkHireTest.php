<?php

namespace Tests\Feature;

use App\Domain\Hiring\BulkHireService;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\DealDeliverable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class BulkHireTest extends TestCase
{
    use RefreshDatabase;

    public function test_hiring_five_creators_creates_five_deals_with_separate_deliverables(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creators = collect(range(1, 5))->map(fn ($i) => User::create(['name' => "Creator {$i}", 'email' => "c{$i}@example.com", 'password' => 'secret123A']));
        $campaign = new Campaign([
            'title' => 'Festival push', 'category' => 'food',
            'deliverables' => ['1 Reel', '3 Stories'], 'status' => 'open',
        ]);
        $campaign->owner()->associate($brand)->save();

        $deals = (new BulkHireService)->hire($campaign, $creators->pluck('id')->all(), 200_000);

        $this->assertCount(5, $deals);
        $this->assertSame(5, Deal::count());
        $this->assertSame($creators->pluck('id')->sort()->values()->all(), collect($deals)->pluck('creator_user_id')->sort()->values()->all());
        $this->assertSame(5, Deal::where('status', 'awaiting_escrow')->count());
        $this->assertSame(5, Deal::where('source', 'bulk_hire')->count());
        $this->assertSame(5, collect($deals)->pluck('reference')->unique()->count());
        $this->assertSame(10, DealDeliverable::count());
        $this->assertTrue($campaign->fresh()->is_bulk_hire);

        foreach ($deals as $deal) {
            $this->assertSame(200_000, $deal->amount_minor);
            $this->assertSame(2, $deal->deliverables()->count());
            $this->assertSame($campaign->id, $deal->campaign_id);
        }
    }

    public function test_hiring_fewer_than_five_creators_is_rejected(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creators = collect(range(1, 4))->map(fn ($i) => User::create(['name' => "Creator {$i}", 'email' => "c{$i}@example.com", 'password' => 'secret123A']));
        $campaign = new Campaign(['title' => 'Festival push', 'category' => 'food', 'status' => 'open']);
        $campaign->owner()->associate($brand)->save();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least 5 creators');

        (new BulkHireService)->hire($campaign, $creators->pluck('id')->all(), 200_000);
    }
}
