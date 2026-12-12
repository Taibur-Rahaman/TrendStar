<?php

namespace Tests\Feature;

use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Messages + chat audit fix (2026-12-10): the /messages count was right
 * but the preview always said "No messages yet" (last_message_at was never
 * written), and /chat attributed every message to the bare account name
 * (the sent side was never stored).
 */
class MessagesChatTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function fundedPair(): array
    {
        $brand = $this->makeUser('Brand User', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator User', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        // The chat routes sit behind the first-chat gate, per pair per deal.
        $this->answerSource($creator, 'first_chat', $brand, $deal);
        $this->answerSource($brand, 'first_chat', $creator, $deal);

        return [$brand, $creator, $deal, $deal->conversation];
    }

    public function test_sending_a_message_stamps_last_message_at_and_inbox_agrees(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->assertNull($conversation->fresh()->last_message_at);

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Draft is ready.'])
            ->assertRedirect();
        $this->assertNotNull($conversation->fresh()->last_message_at);

        $this->actingAs($creator)->get('/messages')
            ->assertOk()
            ->assertSee('1 message')
            ->assertDontSee('No messages yet');
    }

    public function test_empty_conversation_still_shows_no_messages_yet(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($creator)->get('/messages')
            ->assertOk()
            ->assertSee('0 messages')
            ->assertSee('No messages yet');
    }

    public function test_brand_mode_post_is_labelled_brand_and_creator_mode_post_is_labelled_creator(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();

        $this->actingAs($brand)->post("/chat/{$conversation->id}/messages", ['body' => 'Please revise the hook.'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'body' => 'Please revise the hook.', 'sent_as' => 'brand']);

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Revised draft sent.'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'body' => 'Revised draft sent.', 'sent_as' => 'creator']);

        $this->actingAs($creator)->get("/chat/{$conversation->id}")
            ->assertOk()
            ->assertSee('<span class="pill gr">Brand</span>', false)
            ->assertSee('<span class="pill gr">Creator</span>', false);
    }

    public function test_creator_account_posting_in_brand_mode_is_labelled_brand(): void
    {
        // The live demo case: the creator-1 account posts while in Brand mode.
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $creator->forceFill(['active_mode' => Mode::Brand])->save();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Posting from the brand side.'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'sent_as' => 'brand']);

        $this->actingAs($brand)->get("/chat/{$conversation->id}")
            ->assertOk()
            ->assertSee('<span class="pill gr">Brand</span>', false)
            ->assertDontSee('<span class="pill gr">Creator</span>', false);
    }

    public function test_stranger_cannot_post_a_message(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);

        $this->actingAs($stranger)->post("/chat/{$conversation->id}/messages", ['body' => 'Let me in.'])
            ->assertForbidden();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_message_from_neither_party_renders_account_name_with_no_pill(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);
        $conversation->messages()->create(['user_id' => $stranger->id, 'body' => 'Posted before the fix.', 'is_flagged' => false]);

        $this->actingAs($creator)->get("/chat/{$conversation->id}")
            ->assertOk()
            ->assertSee('Stranger')
            ->assertDontSee('<span class="pill gr">', false);
    }

    public function test_backfill_migration_labels_old_messages_and_stamps_last_message_at(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->fundedPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);

        // Pre-fix rows: no sent_as, no last_message_at. Raw inserts so the
        // Message::created hook does not stamp them first.
        $latest = now()->subMinutes(10);
        DB::table('messages')->insert([
            ['conversation_id' => $conversation->id, 'sender_user_id' => $brand->id, 'user_id' => $brand->id, 'body' => 'Brand side, old.', 'is_flagged' => false, 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()],
            ['conversation_id' => $conversation->id, 'sender_user_id' => $creator->id, 'user_id' => $creator->id, 'body' => 'Creator side, old.', 'is_flagged' => false, 'created_at' => now()->subMinutes(30), 'updated_at' => now()->subMinutes(30)],
            ['conversation_id' => $conversation->id, 'sender_user_id' => $stranger->id, 'user_id' => $stranger->id, 'body' => 'Neither party, old.', 'is_flagged' => false, 'created_at' => $latest, 'updated_at' => $latest],
        ]);
        DB::table('conversations')->where('id', $conversation->id)->update(['last_message_at' => null]);

        // Re-run just this migration: drop the column, forget the run, migrate.
        Schema::table('messages', fn ($table) => $table->dropColumn('sent_as'));
        DB::table('migrations')->where('migration', '2026_12_11_000800_add_sent_as_to_messages_and_backfill_last_message_at')->delete();
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_11_000800_add_sent_as_to_messages_and_backfill_last_message_at.php', '--force' => true]);

        $this->assertDatabaseHas('messages', ['body' => 'Brand side, old.', 'sent_as' => 'brand']);
        $this->assertDatabaseHas('messages', ['body' => 'Creator side, old.', 'sent_as' => 'creator']);
        // Sender matches neither party: left NULL, never guessed.
        $this->assertDatabaseHas('messages', ['body' => 'Neither party, old.', 'sent_as' => null]);
        $this->assertSame($latest->format('Y-m-d H:i'), $conversation->fresh()->last_message_at->format('Y-m-d H:i'));
    }
}
