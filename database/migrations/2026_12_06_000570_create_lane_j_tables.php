<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lane J tables (Triple Pay + Whitelisting + Creator Ladder + Bulk Hire +
 * Trusted Pair + Ambassador Retainer) — MERGE REWRITE.
 *
 * Numbered 000570: other rebuild lanes use different ranges, so Lane J
 * keeps its own block and never collides with them.
 *
 * Lane B already created `promo_codes` (000417), `affiliate_sales`
 * (000451), `creator_ladder_history` (000431), `trusted_pairs` (000442),
 * `retainers` (000432) and `deal_deliverables` (000437), and already added
 * `campaigns.is_bulk_hire` + `auto_approve_hours` (000419),
 * `creator_profiles.ladder_level` (000403) and `deals.source` +
 * `deals.retainer_id` (000433). This migration only ADDS Lane J's missing
 * columns (guarded) and creates the three genuinely new tables
 * (`triple_pay_earnings`, `whitelisting_licenses`, `retainer_billings`).
 * `creator_ladder_history` needs no ALTER — Lane J's columns are a subset
 * of Lane B's (B additionally has `changed_at` with a default).
 *
 * Lane J's unique(creator_user_id, campaign_id) on promo_codes and
 * unique(brand_user_id, creator_user_id) on trusted_pairs are NOT created
 * at DB level — the services enforce one-code-per-creator-per-campaign and
 * firstOrCreate the pair in code. (B's unique(code) on promo_codes and
 * unique(brand_profile_id, creator_profile_id) on trusted_pairs already
 * exist and are kept.)
 *
 * Brief 1 keys everything on user ids (deals.brand_user_id /
 * creator_user_id, campaigns.user_id); Lane J follows Brief 1. Only
 * creator_ladder_history.creator_profile_id keeps the Lane 3 key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('promo_codes', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('promo_codes', 'campaign_id')) {
                $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete()->after('creator_user_id');
            }
            // `code` (unique), `commission_bps`, `is_active` already exist in Lane B's CREATE.
        });

        Schema::table('affiliate_sales', function (Blueprint $table) {
            if (! Schema::hasColumn('affiliate_sales', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('promo_code_id');
            }
            if (! Schema::hasColumn('affiliate_sales', 'campaign_id')) {
                $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete()->after('creator_user_id');
            }
            if (! Schema::hasColumn('affiliate_sales', 'sale_minor')) {
                $table->unsignedBigInteger('sale_minor')->nullable()->after('campaign_id'); // what the buyer paid (B's sale_amount_minor is the same concept)
            }
            if (! Schema::hasColumn('affiliate_sales', 'order_reference')) {
                $table->string('order_reference', 64)->nullable()->after('commission_minor');
            }
            // `promo_code_id`, `commission_minor` already exist in Lane B's CREATE.
        });

        Schema::create('triple_pay_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('affiliate_sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20); // flat | views | commission
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });

        Schema::create('whitelisting_licenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 20); // instagram | facebook | tiktok | youtube
            $table->unsignedSmallInteger('duration_days'); // 30 | 60
            $table->boolean('is_exclusive')->default(false);
            $table->unsignedBigInteger('fee_minor'); // part of the deal amount, so the 30% cut applies
            $table->string('status', 20)->default('requested'); // requested | active | expired
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // creator_ladder_history: no ALTER needed (see header).

        Schema::table('trusted_pairs', function (Blueprint $table) {
            if (! Schema::hasColumn('trusted_pairs', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('trusted_pairs', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('brand_user_id');
            }
            if (! Schema::hasColumn('trusted_pairs', 'trusted_at')) {
                $table->timestamp('trusted_at')->nullable()->after('creator_user_id');
            }
            // `successful_deals` already exists in Lane B's CREATE.
        });

        Schema::table('retainers', function (Blueprint $table) {
            if (! Schema::hasColumn('retainers', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('retainers', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('brand_user_id');
            }
            if (! Schema::hasColumn('retainers', 'category')) {
                $table->string('category', 40)->nullable()->after('creator_user_id');
            }
            if (! Schema::hasColumn('retainers', 'deliverables')) {
                $table->json('deliverables')->nullable()->after('monthly_amount_minor'); // default: 2 Reels + 1 Story per month
            }
            if (! Schema::hasColumn('retainers', 'is_exclusive')) {
                $table->boolean('is_exclusive')->default(true)->after('deliverables');
            }
            if (! Schema::hasColumn('retainers', 'starts_at')) {
                $table->date('starts_at')->nullable()->after('is_exclusive');
            }
            if (! Schema::hasColumn('retainers', 'ends_at')) {
                $table->date('ends_at')->nullable()->after('starts_at');
            }
            // `duration_months`, `monthly_amount_minor`, `status` already exist in Lane B's CREATE.
        });

        Schema::create('retainer_billings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retainer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamp('billed_at')->nullable();
            $table->timestamps();
            $table->unique(['retainer_id', 'period_start']); // billMonth() is idempotent
        });

        Schema::table('deal_deliverables', function (Blueprint $table) {
            if (! Schema::hasColumn('deal_deliverables', 'description')) {
                $table->text('description')->nullable()->after('title');
            }
            // `title`, `status`, `submitted_at` already exist (B + Lane C).
        });

        Schema::table('creator_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('creator_profiles', 'on_time_delivery_bps')) {
                $table->unsignedSmallInteger('on_time_delivery_bps')->default(10000)->after('ladder_level');
            }
            // `ladder_level` already exists (Lane B 000403).
        });

        Schema::table('deals', function (Blueprint $table) {
            if (! Schema::hasColumn('deals', 'flagged_at')) {
                $table->timestamp('flagged_at')->nullable()->after('status');
            }
            // `source` and `retainer_id` already exist (Lane B 000433).
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn(['flagged_at']);
        });
        Schema::table('creator_profiles', function (Blueprint $table) {
            $table->dropColumn(['on_time_delivery_bps']);
        });
        Schema::table('deal_deliverables', function (Blueprint $table) {
            $table->dropColumn(['description']);
        });
        Schema::dropIfExists('retainer_billings');
        Schema::table('retainers', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn(['brand_user_id', 'creator_user_id', 'category', 'deliverables', 'is_exclusive', 'starts_at', 'ends_at']);
        });
        Schema::table('trusted_pairs', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn(['brand_user_id', 'creator_user_id', 'trusted_at']);
        });
        Schema::dropIfExists('whitelisting_licenses');
        Schema::dropIfExists('triple_pay_earnings');
        Schema::table('affiliate_sales', function (Blueprint $table) {
            $table->dropForeign(['creator_user_id']);
            $table->dropForeign(['campaign_id']);
            $table->dropColumn(['creator_user_id', 'campaign_id', 'sale_minor', 'order_reference']);
        });
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropForeign(['creator_user_id']);
            $table->dropForeign(['campaign_id']);
            $table->dropColumn(['creator_user_id', 'campaign_id']);
        });
    }
};
