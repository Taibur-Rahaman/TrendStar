<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 campaign columns Brief 1 does not have.
     * Brief 1's user_id (brand owner) stays; brand_profile_id is added
     * nullable and populated by a later data migration.
     */
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('campaigns', 'brand_profile_id')) {
                $table->foreignId('brand_profile_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('campaigns', 'type')) {
                $table->string('type', 30)->default('standard'); // standard|challenge|gifting|clipping|live_takeover
            }
            if (! Schema::hasColumn('campaigns', 'niche')) {
                $table->string('niche', 100)->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'platforms')) {
                $table->json('platforms')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'budget_minor')) {
                $table->bigInteger('budget_minor')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'is_featured')) {
                $table->boolean('is_featured')->default(false);
            }
            if (! Schema::hasColumn('campaigns', 'is_bulk_hire')) {
                $table->boolean('is_bulk_hire')->default(false);
            }
            if (! Schema::hasColumn('campaigns', 'deliverable_summary')) {
                $table->json('deliverable_summary')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'auto_approve_hours')) {
                $table->smallInteger('auto_approve_hours')->nullable(); // NULL = platform default (48h auto-approve, 72h review)
            }
            if (! Schema::hasColumn('campaigns', 'created_by_team_member_id')) {
                $table->foreignId('created_by_team_member_id')->nullable()->constrained('brand_team_members')->nullOnDelete();
            }
            if (! Schema::hasColumn('campaigns', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasIndex('campaigns', 'campaigns_status_created_at_index')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->index(['status', 'created_at']);
            });
        }
        if (! Schema::hasIndex('campaigns', 'campaigns_type_niche_index')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->index(['type', 'niche']);
            });
        }
    }

    public function down(): void
    {
        try {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropForeign(['brand_profile_id']);
                $table->dropForeign(['created_by_team_member_id']);
            });
        } catch (\Throwable) {
            // SQLite may not hold these as named constraints; the column drop below still runs.
        }

        foreach (['campaigns_status_created_at_index', 'campaigns_type_niche_index'] as $index) {
            if (Schema::hasIndex('campaigns', $index)) {
                Schema::table('campaigns', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        Schema::table('campaigns', function (Blueprint $table) {
            foreach (['brand_profile_id', 'type', 'niche', 'platforms', 'budget_minor', 'is_featured', 'is_bulk_hire', 'deliverable_summary', 'auto_approve_hours', 'created_by_team_member_id', 'deleted_at'] as $column) {
                if (Schema::hasColumn('campaigns', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
