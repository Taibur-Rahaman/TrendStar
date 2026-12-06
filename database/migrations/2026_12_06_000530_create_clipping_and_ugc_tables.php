<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MERGE REWRITE (Lane F, 2026-12-06): Lane B already CREATEs clipping_deals,
 * clipping_view_snapshots, ugc_listings and ugc_licenses, so this migration
 * only ADDs the Lane F columns those definitions lack (guarded by
 * hasColumn). clipping_rate_floors is new here. The deals ALTER is dropped
 * (Lane B 000433 already adds source + platform_cut_minor); the campaigns
 * ALTER adds Lane F's clipping markers only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('campaigns', 'is_clipping')) {
                $table->boolean('is_clipping')->default(false);
            }
            if (! Schema::hasColumn('campaigns', 'clipping_rate_per_1000_minor')) {
                $table->unsignedBigInteger('clipping_rate_per_1000_minor')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'clipping_video_url')) {
                $table->string('clipping_video_url', 500)->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'clipping_video_path')) {
                $table->string('clipping_video_path', 500)->nullable();
            }
        });

        Schema::create('clipping_rate_floors', function (Blueprint $table) {
            $table->id();
            $table->string('category', 40)->unique();
            $table->unsignedBigInteger('rate_per_1000_minor');
            $table->string('currency', 3)->default('BDT');
            $table->timestamps();
        });

        Schema::table('clipping_deals', function (Blueprint $table) {
            if (! Schema::hasColumn('clipping_deals', 'campaign_id')) {
                $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('clipping_deals', 'video_path')) {
                $table->string('video_path', 500)->nullable();
            }
            if (! Schema::hasColumn('clipping_deals', 'rate_per_1000_minor')) {
                $table->unsignedBigInteger('rate_per_1000_minor')->nullable();
            }
            if (! Schema::hasColumn('clipping_deals', 'budget_minor')) {
                $table->unsignedBigInteger('budget_minor')->nullable();
            }
            if (! Schema::hasColumn('clipping_deals', 'post_url')) {
                $table->string('post_url', 500)->nullable();
            }
            if (! Schema::hasColumn('clipping_deals', 'posted_at')) {
                $table->timestamp('posted_at')->nullable();
            }
            if (! Schema::hasColumn('clipping_deals', 'video_deleted_at')) {
                $table->timestamp('video_deleted_at')->nullable();
            }
        });

        Schema::table('ugc_listings', function (Blueprint $table) {
            if (! Schema::hasColumn('ugc_listings', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('ugc_listings', 'video_path')) {
                $table->string('video_path', 500)->nullable();
            }
        });

        Schema::table('ugc_licenses', function (Blueprint $table) {
            if (! Schema::hasColumn('ugc_licenses', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ugc_licenses', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropColumn(['brand_user_id']);
        });
        Schema::table('ugc_listings', function (Blueprint $table) {
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn(['creator_user_id', 'video_path']);
        });
        Schema::table('clipping_deals', function (Blueprint $table) {
            $table->dropForeign(['campaign_id']);
            $table->dropColumn(['campaign_id', 'video_path', 'rate_per_1000_minor', 'budget_minor', 'post_url', 'posted_at', 'video_deleted_at']);
        });
        Schema::dropIfExists('clipping_rate_floors');
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['is_clipping', 'clipping_rate_per_1000_minor', 'clipping_video_url', 'clipping_video_path']);
        });
    }
};
