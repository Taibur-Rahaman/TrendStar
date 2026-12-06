<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Challenge Campaign pools (MERGE REWRITE).
 *
 * Lane B already created `challenge_pools` (000422), so this migration only
 * ADDS Lane I's columns to it (guarded). Lane B's `campaign_id` stays
 * (relaxed to nullable by a merge edit to 000422 — Lane I pools are
 * brand-based and carry no campaign); `max_participants` (B) and
 * `participant_limit` (I) coexist, each side reads its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenge_pools', function (Blueprint $table) {
            if (! Schema::hasColumn('challenge_pools', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->after('id');
            }
            if (! Schema::hasColumn('challenge_pools', 'participant_limit')) {
                $table->unsignedTinyInteger('participant_limit')->nullable()->after('brand_user_id'); // enforced 10–20
            }
            if (! Schema::hasColumn('challenge_pools', 'participation_pay_minor')) {
                $table->unsignedBigInteger('participation_pay_minor')->nullable()->after('pool_amount_minor'); // per participant, from the remainder
            }
            if (! Schema::hasColumn('challenge_pools', 'prize_split')) {
                $table->json('prize_split')->nullable()->after('participation_pay_minor'); // [50, 30, 20] top-3 percent of the pool
            }
            if (! Schema::hasColumn('challenge_pools', 'entry_deadline')) {
                $table->dateTime('entry_deadline')->nullable()->after('prize_split');
            }
            if (! Schema::hasColumn('challenge_pools', 'escrowed_at')) {
                $table->dateTime('escrowed_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('challenge_pools', 'judged_at')) {
                $table->dateTime('judged_at')->nullable()->after('escrowed_at');
            }
            // `pool_amount_minor`, `currency`, `hashtag`, `theme`, `status`
            // already exist in Lane B's CREATE.
        });
    }

    public function down(): void
    {
        Schema::table('challenge_pools', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropColumn([
                'brand_user_id', 'participant_limit', 'participation_pay_minor',
                'prize_split', 'entry_deadline', 'escrowed_at', 'judged_at',
            ]);
        });
    }
};
