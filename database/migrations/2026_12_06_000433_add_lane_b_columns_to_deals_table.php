<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 deal columns Brief 1 does not have.
     * Conflict resolutions encoded here:
     * - deals.reference (Brief 1) is KEPT; uuid is a nullable unique extra.
     * - deals.brand_user_id / creator_user_id (Brief 1) WIN; the profile FKs
     *   are added nullable and populated by a later data migration.
     * - platform_cut_minor is the standard name (Brief 1's commission_minor
     *   is kept alongside it and unified at merge).
     * - New money columns are NULLABLE so the alter cannot fail on a table
     *   with rows; backfill + tighten after reconciliation.
     * - Referral snapshot columns are Admin/referrer only — never in
     *   brand/creator order-history views. Total referral is capped at 10%.
     */
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            if (! Schema::hasColumn('deals', 'uuid')) {
                $table->char('uuid', 36)->nullable();
            }
            if (! Schema::hasColumn('deals', 'brand_profile_id')) {
                $table->foreignId('brand_profile_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'creator_profile_id')) {
                $table->foreignId('creator_profile_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'custom_service_id')) {
                $table->foreignId('custom_service_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'creator_package_id')) {
                $table->foreignId('creator_package_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'ugc_listing_id')) {
                $table->foreignId('ugc_listing_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'retainer_id')) {
                $table->foreignId('retainer_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'source')) {
                $table->string('source', 30)->nullable(); // campaign|direct_hire|custom_service|package|ugc_purchase|retainer_month|clipping|challenge_prize|live_takeover
            }
            if (! Schema::hasColumn('deals', 'payment_rail')) {
                $table->string('payment_rail', 30)->default('escrow'); // escrow|p2p|crypto|direct_bank
            }
            if (! Schema::hasColumn('deals', 'guarantee_applies')) {
                $table->boolean('guarantee_applies')->default(false);
            }
            if (! Schema::hasColumn('deals', 'base_amount_minor')) {
                $table->bigInteger('base_amount_minor')->nullable();
            }
            if (! Schema::hasColumn('deals', 'addons_amount_minor')) {
                $table->bigInteger('addons_amount_minor')->nullable()->default(0);
            }
            if (! Schema::hasColumn('deals', 'gateway_fee_minor')) {
                $table->bigInteger('gateway_fee_minor')->nullable()->default(0); // paid separately by brand
            }
            if (! Schema::hasColumn('deals', 'platform_cut_minor')) {
                $table->bigInteger('platform_cut_minor')->nullable(); // 30% of amount_minor
            }
            if (! Schema::hasColumn('deals', 'milestone_mode')) {
                $table->string('milestone_mode', 20)->default('full_upfront'); // full_upfront|fifty_fifty
            }
            if (! Schema::hasColumn('deals', 'is_duo')) {
                $table->boolean('is_duo')->default(false);
            }
            if (! Schema::hasColumn('deals', 'team_member_id')) {
                $table->foreignId('team_member_id')->nullable()->constrained('brand_team_members')->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'escrowed_at')) {
                $table->timestamp('escrowed_at')->nullable();
            }
            if (! Schema::hasColumn('deals', 'posted_at')) {
                $table->timestamp('posted_at')->nullable();
            }
            if (! Schema::hasColumn('deals', 'completed_at')) {
                $table->timestamp('completed_at')->nullable();
            }
            if (! Schema::hasColumn('deals', 'deadline')) {
                $table->date('deadline')->nullable();
            }
            if (! Schema::hasColumn('deals', 'dispute_deadline_at')) {
                $table->timestamp('dispute_deadline_at')->nullable();
            }
            if (! Schema::hasColumn('deals', 'referral_first_referrer_id')) {
                $table->foreignId('referral_first_referrer_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'referral_first_share_minor')) {
                $table->bigInteger('referral_first_share_minor')->nullable()->default(0);
            }
            if (! Schema::hasColumn('deals', 'referral_position_holder_id')) {
                $table->foreignId('referral_position_holder_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'referral_position_share_minor')) {
                $table->bigInteger('referral_position_share_minor')->nullable()->default(0);
            }
            if (! Schema::hasColumn('deals', 'referral_total_minor')) {
                $table->bigInteger('referral_total_minor')->nullable()->default(0); // capped at 10% of amount
            }
            if (! Schema::hasColumn('deals', 'referral_decay_deal_no')) {
                $table->smallInteger('referral_decay_deal_no')->nullable();
            }
            if (! Schema::hasColumn('deals', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasIndex('deals', 'deals_uuid_unique')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->unique('uuid');
            });
        }
        if (! Schema::hasIndex('deals', 'deals_status_approved_at_index')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->index(['status', 'approved_at']);
            });
        }
        if (! Schema::hasIndex('deals', 'deals_payment_rail_status_index')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->index(['payment_rail', 'status']);
            });
        }
    }

    public function down(): void
    {
        foreach (['deals_uuid_unique'] as $index) {
            if (Schema::hasIndex('deals', $index)) {
                Schema::table('deals', function (Blueprint $table) use ($index) {
                    $table->dropUnique($index);
                });
            }
        }
        foreach (['deals_status_approved_at_index', 'deals_payment_rail_status_index'] as $index) {
            if (Schema::hasIndex('deals', $index)) {
                Schema::table('deals', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        try {
            Schema::table('deals', function (Blueprint $table) {
                foreach (['brand_profile_id', 'creator_profile_id', 'custom_service_id', 'creator_package_id', 'ugc_listing_id', 'retainer_id', 'team_member_id', 'referral_first_referrer_id', 'referral_position_holder_id'] as $column) {
                    $table->dropForeign([$column]);
                }
            });
        } catch (\Throwable) {
            // SQLite may not hold these as named constraints; the column drop below still runs.
        }

        Schema::table('deals', function (Blueprint $table) {
            foreach (['uuid', 'brand_profile_id', 'creator_profile_id', 'custom_service_id', 'creator_package_id', 'ugc_listing_id', 'retainer_id', 'source', 'payment_rail', 'guarantee_applies', 'base_amount_minor', 'addons_amount_minor', 'gateway_fee_minor', 'platform_cut_minor', 'milestone_mode', 'is_duo', 'team_member_id', 'escrowed_at', 'posted_at', 'completed_at', 'deadline', 'dispute_deadline_at', 'referral_first_referrer_id', 'referral_first_share_minor', 'referral_position_holder_id', 'referral_position_share_minor', 'referral_total_minor', 'referral_decay_deal_no', 'deleted_at'] as $column) {
                if (Schema::hasColumn('deals', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
