<?php

namespace Tests\Feature;

use App\Domain\Deals\AutoApproveDrafts;
use App\Models\Deal;
use App\Models\DealDeliverable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AutoApproveTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_unflagged_draft_auto_approves_and_starts_the_seven_day_hold(): void
    {
        [$brand, $creator] = $this->users();
        $deal = Deal::create([
            'reference' => 'TS-20418', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 250_000, 'status' => 'draft_submitted',
        ]);

        // Submitted 49 hours ago: the 48h auto-approve window has passed.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));
        $deal->markDraftSubmitted();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));

        $approved = (new AutoApproveDrafts)->run();

        $this->assertSame(1, $approved);
        $this->assertSame('in_hold', $deal->fresh()->status);
        $this->assertNotNull($deal->fresh()->approved_at);
        $this->assertEquals(CarbonImmutable::parse('2026-12-13 10:00:00', 'UTC'), $deal->fresh()->payout_release_at);
    }

    public function test_flagged_deals_and_revision_requested_deliverables_block_auto_approve(): void
    {
        [$brand, $creator] = $this->users();

        $flagged = Deal::create([
            'reference' => 'TS-10001', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Flagged', 'amount_minor' => 100_000, 'status' => 'draft_submitted',
            'flagged_at' => now(),
        ]);
        $revision = Deal::create([
            'reference' => 'TS-10002', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Revision', 'amount_minor' => 100_000, 'status' => 'draft_submitted',
        ]);
        DealDeliverable::create(['deal_id' => $revision->id, 'title' => '1 Reel', 'status' => 'revision_requested']);

        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));
        $flagged->markDraftSubmitted();
        $revision->markDraftSubmitted();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));

        $approved = (new AutoApproveDrafts)->run();

        $this->assertSame(0, $approved);
        $this->assertSame('draft_submitted', $flagged->fresh()->status);
        $this->assertSame('draft_submitted', $revision->fresh()->status);
        $this->assertNull($flagged->fresh()->approved_at);
        $this->assertNull($revision->fresh()->approved_at);
    }

    public function test_the_artisan_command_auto_approves_due_drafts(): void
    {
        [$brand, $creator] = $this->users();
        $deal = Deal::create([
            'reference' => 'TS-20418', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 250_000, 'status' => 'draft_submitted',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));
        $deal->markDraftSubmitted();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));

        $exit = Artisan::call('trendstar:auto-approve-drafts');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Auto-approved 1 draft(s)', Artisan::output());
        $this->assertSame('in_hold', $deal->fresh()->status);
    }

    /** @return array{User, User} */
    private function users(): array
    {
        return [
            User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']),
            User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']),
        ];
    }
}
