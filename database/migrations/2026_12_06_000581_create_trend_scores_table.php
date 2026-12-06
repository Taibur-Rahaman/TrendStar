<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lane K — TrendScore storage (MERGE REWRITE).
 *
 * Lane B already created `trend_scores` (000428, keyed on
 * creator_profile_id / brand_profile_id with bps component columns), so
 * this migration only ADDS Lane K's pair columns (guarded). Lane K's
 * unique(brand_user_id, creator_user_id) is NOT created at DB level —
 * the refresh service upserts the pair row in code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trend_scores', function (Blueprint $table) {
            if (! Schema::hasColumn('trend_scores', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('trend_scores', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('brand_user_id');
            }
            if (! Schema::hasColumn('trend_scores', 'components')) {
                $table->json('components')->nullable()->after('score'); // per-component scores + weights used
            }
            if (! Schema::hasColumn('trend_scores', 'deals_count')) {
                $table->unsignedInteger('deals_count')->default(0)->after('components');
            }
            if (! Schema::hasColumn('trend_scores', 'provisional')) {
                $table->boolean('provisional')->default(true)->after('deals_count'); // true while deals_count < 3
            }
            if (! Schema::hasColumn('trend_scores', 'calculated_at')) {
                $table->timestamp('calculated_at')->nullable()->after('provisional');
            }
            // `score` already exists in Lane B's CREATE. B's `deals_counted`
            // and K's `deals_count` coexist, each side reads its own.
        });
    }

    public function down(): void
    {
        Schema::table('trend_scores', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn(['brand_user_id', 'creator_user_id', 'components', 'deals_count', 'provisional', 'calculated_at']);
        });
    }
};
