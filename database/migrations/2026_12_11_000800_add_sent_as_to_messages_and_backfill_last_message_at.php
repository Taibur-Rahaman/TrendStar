<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Messages-chat audit fix (2026-12-10).
     *
     * 1. `messages.sent_as` (nullable `creator`/`brand`): records which side
     *    a message was sent from. Nullable so pre-fix rows are not forced
     *    into a guess — the backfill below labels a row only where the
     *    sender unambiguously matches one side of the conversation.
     * 2. Backfill `conversations.last_message_at` from the newest message
     *    per conversation. The column existed since the conversations table
     *    was created but was never written anywhere, so every conversation
     *    rendered "No messages yet" next to a correct message count.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('sent_as', 20)->nullable()->after('sender_user_id');
        });

        // Backfill sent_as only where the sender is unambiguously one side.
        // A sender matching neither party (e.g. the live demo row sent by
        // the creator-1 account from Brand mode) stays NULL: do not guess.
        DB::statement("UPDATE messages SET sent_as = 'brand' WHERE sent_as IS NULL AND EXISTS (SELECT 1 FROM conversations WHERE conversations.id = messages.conversation_id AND conversations.brand_user_id = COALESCE(messages.sender_user_id, messages.user_id))");
        DB::statement("UPDATE messages SET sent_as = 'creator' WHERE sent_as IS NULL AND EXISTS (SELECT 1 FROM conversations WHERE conversations.id = messages.conversation_id AND conversations.creator_user_id = COALESCE(messages.sender_user_id, messages.user_id))");

        // Heal already-sent conversations: newest message timestamp each.
        DB::statement('UPDATE conversations SET last_message_at = (SELECT MAX(created_at) FROM messages WHERE messages.conversation_id = conversations.id) WHERE EXISTS (SELECT 1 FROM messages WHERE messages.conversation_id = conversations.id)');
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('sent_as');
        });

        // last_message_at was NULL on every row before this migration (the
        // column was never maintained), so rolling back restores that state.
        DB::statement('UPDATE conversations SET last_message_at = NULL');
    }
};
