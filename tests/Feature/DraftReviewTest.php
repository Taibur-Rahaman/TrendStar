<?php

namespace Tests\Feature;

use App\Domain\Deals\DraftService;
use App\Enums\Mode;
use App\Models\Deal;
use App\Models\Report;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class DraftReviewTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function fundedPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);

        // The draft route sits behind the first-deal gate.
        $this->answerSource($creator, 'first_deal');

        return [$brand, $creator, $deal];
    }

    private function submitDraft(Deal $deal): void
    {
        Storage::fake('local');
        $this->actingAs($deal->creator)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
            'caption' => 'Tasty reel draft',
        ])->assertRedirect();
    }

    public function test_creator_submits_draft_and_review_window_is_72_hours(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC'));

        $this->submitDraft($deal);

        $deal = $deal->fresh();
        $this->assertSame('draft_submitted', $deal->status);
        $this->assertEquals(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'), $deal->draft_review_due_at);
        // WS-5C §5.7: auto-approve is now the same 72h as the review window.
        $this->assertEquals(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'), $deal->auto_approve_at);
        $this->assertDatabaseHas('deal_deliverables', ['deal_id' => $deal->id, 'status' => 'draft_submitted', 'caption' => 'Tasty reel draft']);
    }

    public function test_brand_approve_starts_seven_day_hold_and_finalises_30_percent(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $this->submitDraft($deal);

        $this->actingAs($brand)->post("/deals/{$deal->id}/draft/review", ['action' => 'approve'])->assertRedirect();

        $deal = $deal->fresh();
        $this->assertSame('in_hold', $deal->status);
        $this->assertSame(300000, $deal->commission_minor); // 30% of BDT 10,000
        $this->assertSame(0, $deal->cashback_minor); // 1st deal of the month: no cashback
        $this->assertSame(700000, $deal->creator_net_minor);
        $this->assertSame(7, $deal->holdDaysRemaining());
        $this->assertDatabaseHas('payouts', ['deal_id' => $deal->id, 'amount_minor' => 700000, 'status' => 'queued']);
    }

    public function test_first_revision_round_is_free(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $this->submitDraft($deal);

        $this->actingAs($brand)->post("/deals/{$deal->id}/draft/review", ['action' => 'request_revision'])->assertRedirect();

        $deal = $deal->fresh();
        $this->assertSame('funded', $deal->status);
        $this->assertSame(1000000, $deal->amount_minor);
        $this->assertDatabaseHas('deal_deliverables', ['deal_id' => $deal->id, 'status' => 'revision_requested']);
    }

    public function test_revision_round_three_requires_a_fee_that_joins_the_deal(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $drafts = app(DraftService::class);

        // Rounds 1 and 2 are free.
        $drafts->submitDraft($deal->fresh(), 'draft1.mp4');
        $drafts->reviewDraft($deal->fresh(), 'request_revision');
        $drafts->submitDraft($deal->fresh(), 'draft2.mp4');
        $drafts->reviewDraft($deal->fresh(), 'request_revision');

        // Round 3 without a fee is refused.
        $drafts->submitDraft($deal->fresh(), 'draft3.mp4');
        $this->actingAs($brand)->post("/deals/{$deal->id}/draft/review", ['action' => 'request_revision'])
            ->assertSessionHasErrors('action');

        // Round 3 with a BDT 150 fee joins the deal amount.
        $this->actingAs($brand)->post("/deals/{$deal->id}/draft/review", ['action' => 'request_revision', 'extra_revision_fee' => 150])
            ->assertRedirect();
        $deal = $deal->fresh();
        $this->assertSame(1015000, $deal->amount_minor);
        $this->assertDatabaseHas('deal_addons', ['deal_id' => $deal->id, 'code' => 'extra_revision', 'amount_minor' => 15000]);
    }

    public function test_unflagged_draft_auto_approves_after_72_hours(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $this->submitDraft($deal);
        $this->travelTo(now()->addHours(73));

        $this->artisan('trendstar:auto-approve-drafts')->assertOk();

        $this->assertSame('in_hold', $deal->fresh()->status);
    }

    public function test_flagged_draft_does_not_auto_approve(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $this->submitDraft($deal);
        Report::create(['deal_id' => $deal->id, 'reporter_id' => $brand->id, 'reason' => 'Suspicious draft', 'status' => 'open']);
        $this->travelTo(now()->addHours(73));

        $this->artisan('trendstar:auto-approve-drafts')->assertOk();

        $this->assertSame('draft_submitted', $deal->fresh()->status);
    }

    public function test_creator_posts_final_link_on_approved_deal(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->approvedDeal($brand, $creator);

        $this->actingAs($creator)->post("/deals/{$deal->id}/final-link", ['final_url' => 'https://www.youtube.com/watch?v=abc123'])
            ->assertRedirect();

        $deal = $deal->fresh();
        $this->assertNotNull($deal->posted_at);
        $this->assertDatabaseHas('deal_deliverables', ['deal_id' => $deal->id, 'status' => 'posted', 'final_url' => 'https://www.youtube.com/watch?v=abc123']);
    }

    public function test_final_link_must_be_a_social_host(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $deal = $this->approvedDeal($brand, $creator);

        $this->actingAs($creator)->post("/deals/{$deal->id}/final-link", ['final_url' => 'https://example.com/video'])
            ->assertSessionHasErrors('final_url');
        $this->assertNull($deal->fresh()->posted_at);
    }

    public function test_non_creator_cannot_submit_a_draft(): void
    {
        [$brand, $creator, $deal] = $this->fundedPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);

        // Answer first, so the request reaches the authorization check
        // instead of the first-deal gate.
        $this->answerSource($stranger, 'first_deal');

        Storage::fake('local');
        $this->actingAs($stranger)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
        ])->assertForbidden();
    }

    public function test_second_deal_of_the_month_gets_ten_percent_cashback(): void
    {
        [$brand, $creator] = [$this->makeUser('Brand', 'b@example.com', Mode::Brand), $this->makeUser('Creator', 'c@example.com', Mode::Creator)];
        $first = $this->approvedDeal($brand, $creator, 10000);
        $this->assertSame(0, $first->cashback_minor);

        $second = $this->approvedDeal($brand, $creator, 10000);
        $this->assertSame(100000, $second->cashback_minor); // 10% of BDT 10,000
        $this->assertSame(800000, $second->creator_net_minor);
    }
}
