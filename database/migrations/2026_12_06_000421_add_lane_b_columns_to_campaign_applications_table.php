<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 application columns Brief 1 does not have.
     * Brief 1's user_id (applying creator) stays; creator_profile_id is
     * added nullable and populated by a later data migration.
     */
    public function up(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('campaign_applications', 'creator_profile_id')) {
                $table->foreignId('creator_profile_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('campaign_applications', 'proposed_amount_minor')) {
                $table->bigInteger('proposed_amount_minor')->nullable();
            }
            if (! Schema::hasColumn('campaign_applications', 'currency')) {
                $table->char('currency', 3)->default('BDT');
            }
            if (! Schema::hasColumn('campaign_applications', 'applied_at')) {
                $table->timestamp('applied_at')->nullable();
            }
            if (! Schema::hasColumn('campaign_applications', 'decided_at')) {
                $table->timestamp('decided_at')->nullable();
            }
        });

        if (! Schema::hasIndex('campaign_applications', 'campaign_applications_campaign_id_creator_profile_id_unique')) {
            Schema::table('campaign_applications', function (Blueprint $table) {
                $table->unique(['campaign_id', 'creator_profile_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('campaign_applications', 'campaign_applications_campaign_id_creator_profile_id_unique')) {
            Schema::table('campaign_applications', function (Blueprint $table) {
                $table->dropUnique('campaign_applications_campaign_id_creator_profile_id_unique');
            });
        }

        try {
            Schema::table('campaign_applications', function (Blueprint $table) {
                $table->dropForeign(['creator_profile_id']);
            });
        } catch (\Throwable) {
            // SQLite may not hold this as a named constraint; the column drop below still runs.
        }

        Schema::table('campaign_applications', function (Blueprint $table) {
            foreach (['creator_profile_id', 'proposed_amount_minor', 'currency', 'applied_at', 'decided_at'] as $column) {
                if (Schema::hasColumn('campaign_applications', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
