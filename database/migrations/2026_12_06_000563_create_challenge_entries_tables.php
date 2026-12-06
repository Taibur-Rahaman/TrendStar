<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Challenge entries, view reports and prizes (MERGE REWRITE).
 *
 * Lane B already created `challenge_entries` (000423), so this migration
 * only ADDS Lane I's columns to it (guarded) and creates the two genuinely
 * new tables `challenge_view_reports` and `challenge_prizes`. Lane B's
 * `creator_profile_id` stays (relaxed to nullable by a merge edit to 000423
 * — Lane I entries carry `creator_user_id`); `views_counted` (B) and
 * `counted_views` (I) coexist, each side reads its own. Lane I's
 * unique(pool, creator_user_id) is NOT created at DB level — the service
 * enforces one entry per creator per pool in code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenge_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('challenge_entries', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->after('challenge_pool_id');
            }
            if (! Schema::hasColumn('challenge_entries', 'submitted_at')) {
                $table->dateTime('submitted_at')->nullable()->after('video_url');
            }
            if (! Schema::hasColumn('challenge_entries', 'counted_views')) {
                $table->unsignedBigInteger('counted_views')->default(0)->after('submitted_at');
            }
            if (! Schema::hasColumn('challenge_entries', 'rank')) {
                $table->unsignedTinyInteger('rank')->nullable()->after('counted_views'); // set by judge()
            }
            if (! Schema::hasColumn('challenge_entries', 'status')) {
                $table->string('status', 20)->default('submitted')->after('rank'); // submitted | ranked | paid
            }
            // `challenge_pool_id`, `video_url`, `views_counted`,
            // `rank_position`, `prize_amount_minor`,
            // `participation_amount_minor`, `currency`, `payout_status`
            // already exist in Lane B's CREATE.
        });

        Schema::create('challenge_view_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('reported_views');
            $table->unsignedBigInteger('counted_views')->default(0); // 0 when outside the window
            $table->dateTime('reported_at');
            $table->timestamps();
        });

        Schema::create('challenge_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_pool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('challenge_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('creator_user_id')->constrained('users');
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->index(); // prize | participation
            $table->unsignedTinyInteger('rank')->nullable(); // 1–3 for prizes
            $table->unsignedBigInteger('gross_minor');
            $table->string('currency', 3)->default('BDT');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_prizes');
        Schema::dropIfExists('challenge_view_reports');
        Schema::table('challenge_entries', function (Blueprint $table) {
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn(['creator_user_id', 'submitted_at', 'counted_views', 'rank', 'status']);
        });
    }
};
