<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lane K — connected social accounts + stat snapshots (MERGE REWRITE).
 *
 * `social_accounts` is genuinely new (Lane B's table is
 * `connected_social_accounts`, a different table for bio verification),
 * so its CREATE is kept. Lane B already created `social_stat_snapshots`
 * (000426, keyed on `connected_social_account_id`), so this migration only
 * ADDS Lane K's columns to it (guarded). Lane K's
 * unique(social_account_id, snapshot_date) is NOT created at DB level —
 * the nightly job skips already-snapshotted days in code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20); // facebook | instagram | youtube | tiktok
            $table->string('provider_account_id')->nullable();
            $table->text('access_token')->nullable(); // encrypted at rest
            $table->text('refresh_token')->nullable(); // encrypted at rest
            $table->timestamp('token_expires_at')->nullable(); // 60 days from connect
            $table->string('status', 20)->default('connected'); // connected | expired | disconnected
            $table->timestamp('connected_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'platform']);
        });

        Schema::table('social_stat_snapshots', function (Blueprint $table) {
            if (! Schema::hasColumn('social_stat_snapshots', 'social_account_id')) {
                $table->foreignId('social_account_id')->nullable()->constrained()->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('social_stat_snapshots', 'avg_view')) {
                $table->unsignedBigInteger('avg_view')->default(0)->after('views_prev_30d');
            }
            if (! Schema::hasColumn('social_stat_snapshots', 'engagement_rate')) {
                $table->decimal('engagement_rate', 5, 2)->default(0)->after('avg_view');
            }
            if (! Schema::hasColumn('social_stat_snapshots', 'change_vs_prev_30d_percent')) {
                $table->decimal('change_vs_prev_30d_percent', 8, 2)->nullable()->after('engagement_rate');
            }
            // `snapshot_date`, `followers`, `views_prev_30d` already exist
            // in Lane B's CREATE. B's `engagement_rate_bps` (integer bps)
            // and K's `engagement_rate` (decimal percent) are different
            // columns; both exist, each side reads its own.
        });
    }

    public function down(): void
    {
        Schema::table('social_stat_snapshots', function (Blueprint $table) {
            $table->dropForeign(['social_account_id']);
            $table->dropColumn(['social_account_id', 'avg_view', 'engagement_rate', 'change_vs_prev_30d_percent']);
        });
        Schema::dropIfExists('social_accounts');
    }
};
