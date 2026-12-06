<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 public-profile columns Brief 1 does not have.
     * Brief 1's avg_views / engagement_rate / completed_deals / rating /
     * is_available / trend_score columns are KEPT — the Lane 3 *_bps /
     * *_count / available_for_work variants are added alongside them and
     * unified at merge (standard: avg_views_last_10).
     */
    public function up(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('creator_profiles', 'avatar_path')) {
                $table->string('avatar_path')->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'niches')) {
                $table->json('niches')->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'languages')) {
                $table->json('languages')->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'audience_age_range')) {
                $table->string('audience_age_range', 50)->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'audience_locations')) {
                $table->json('audience_locations')->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'avg_views_last_10')) {
                $table->bigInteger('avg_views_last_10')->default(0);
            }
            if (! Schema::hasColumn('creator_profiles', 'engagement_rate_bps')) {
                $table->integer('engagement_rate_bps')->default(0);
            }
            if (! Schema::hasColumn('creator_profiles', 'is_virtual')) {
                $table->boolean('is_virtual')->default(false);
            }
            if (! Schema::hasColumn('creator_profiles', 'virtual_owner_user_id')) {
                $table->foreignId('virtual_owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('creator_profiles', 'ladder_level')) {
                $table->string('ladder_level', 20)->default('seed'); // seed|rising|star|ambassador
            }
            if (! Schema::hasColumn('creator_profiles', 'completed_deals_count')) {
                $table->integer('completed_deals_count')->default(0);
            }
            if (! Schema::hasColumn('creator_profiles', 'avg_rating_bps')) {
                $table->integer('avg_rating_bps')->default(0);
            }
            if (! Schema::hasColumn('creator_profiles', 'available_for_work')) {
                $table->boolean('available_for_work')->default(true);
            }
            if (! Schema::hasColumn('creator_profiles', 'is_featured')) {
                $table->boolean('is_featured')->default(false);
            }
            if (! Schema::hasColumn('creator_profiles', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasIndex('creator_profiles', 'creator_profiles_ladder_level_index')) {
            Schema::table('creator_profiles', function (Blueprint $table) {
                $table->index('ladder_level');
            });
        }
        if (! Schema::hasIndex('creator_profiles', 'creator_profiles_display_name_index')) {
            Schema::table('creator_profiles', function (Blueprint $table) {
                $table->index('display_name');
            });
        }
    }

    public function down(): void
    {
        try {
            Schema::table('creator_profiles', function (Blueprint $table) {
                $table->dropForeign(['virtual_owner_user_id']);
            });
        } catch (\Throwable) {
            // SQLite may not hold this as a named constraint; the column drop below still runs.
        }

        foreach (['creator_profiles_ladder_level_index', 'creator_profiles_display_name_index'] as $index) {
            if (Schema::hasIndex('creator_profiles', $index)) {
                Schema::table('creator_profiles', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        Schema::table('creator_profiles', function (Blueprint $table) {
            foreach (['avatar_path', 'niches', 'languages', 'audience_age_range', 'audience_locations', 'avg_views_last_10', 'engagement_rate_bps', 'is_virtual', 'virtual_owner_user_id', 'ladder_level', 'completed_deals_count', 'avg_rating_bps', 'available_for_work', 'is_featured', 'deleted_at'] as $column) {
                if (Schema::hasColumn('creator_profiles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
