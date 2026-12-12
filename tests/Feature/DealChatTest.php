<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class DealChatTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function fundedPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        // The chat routes sit behind the first-chat gate, per pair per deal.
        $this->answerSource($creator, 'first_chat', $brand, $deal);
        $this->answerSource($brand, 'first_chat', $creator, $deal);

        return [$brand, $creator, $deal, $deal->conversation];
    }

    public function test_party_can_view_the_chat_and_stranger_gets_403(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);

        $this->actingAs($creator)->get("/chat/{$conversation->id}")->assertOk()->assertSee($deal->title);
        $this->actingAs($stranger)->get("/chat/{$conversation->id}")->assertForbidden();
    }

    public function test_party_can_send_a_message(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Draft is ready for review.'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'body' => 'Draft is ready for review.', 'is_flagged' => false]);
    }

    public function test_phone_number_is_blocked_and_not_stored(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Call me on 01712345678 please'])
            ->assertSessionHasErrors('body');
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_spaced_and_dashed_phone_is_blocked(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'My number is +880 17-1234-5678'])
            ->assertSessionHasErrors('body');
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_external_link_blocked_but_internal_link_allowed(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'See https://example.com/video'])
            ->assertSessionHasErrors('body');

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'See https://trendstar.com.bd/campaigns for details'])
            ->assertRedirect();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_price_numbers_are_allowed(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'My rate is BDT 5,000 for the reel.'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['body' => 'My rate is BDT 5,000 for the reel.']);
    }

    public function test_reporting_a_message_creates_an_open_report_and_flags_it(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $message = $conversation->messages()->create(['user_id' => $creator->id, 'body' => 'Hello', 'is_flagged' => false]);

        $this->actingAs($brand)->post("/chat/{$conversation->id}/messages/{$message->id}/report", ['reason' => 'Suspicious content'])
            ->assertRedirect();
        $this->assertDatabaseHas('reports', ['message_id' => $message->id, 'status' => 'open']);
        $this->assertTrue($message->fresh()->is_flagged);
    }
}
