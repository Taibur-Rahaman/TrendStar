<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Live Selling / Page Takeover (MERGE REWRITE).
 *
 * Lane B already created `live_sessions` (000438), so this migration only
 * ADDS Lane I's columns to it (guarded) and creates the genuinely new
 * `live_session_products` table. `deals.source` already exists (Lane B), so
 * the guarded add is a no-op — and down() deliberately does NOT drop it,
 * because that column belongs to Lane B's schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('deals', 'source')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->string('source', 30)->default('deal')->after('campaign_id')->index();
            });
        }

        Schema::table('live_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('live_sessions', 'brand_user_id')) {
                $table->foreignId('brand_user_id')->nullable()->constrained('users')->after('deal_id');
            }
            if (! Schema::hasColumn('live_sessions', 'creator_user_id')) {
                $table->foreignId('creator_user_id')->nullable()->constrained('users')->after('brand_user_id');
            }
            if (! Schema::hasColumn('live_sessions', 'title')) {
                $table->string('title')->nullable()->after('creator_user_id');
            }
            if (! Schema::hasColumn('live_sessions', 'flat_fee_minor')) {
                $table->unsignedBigInteger('flat_fee_minor')->nullable()->after('title');
            }
            if (! Schema::hasColumn('live_sessions', 'affiliate_rate_percent')) {
                $table->unsignedTinyInteger('affiliate_rate_percent')->nullable()->after('flat_fee_minor'); // null = lane default (10%)
            }
            if (! Schema::hasColumn('live_sessions', 'promo_code')) {
                $table->string('promo_code', 40)->nullable()->after('affiliate_rate_percent');
            }
            if (! Schema::hasColumn('live_sessions', 'takeover_instructions')) {
                $table->text('takeover_instructions')->nullable()->after('promo_code');
            }
            if (! Schema::hasColumn('live_sessions', 'started_at')) {
                $table->dateTime('started_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('live_sessions', 'completed_at')) {
                $table->dateTime('completed_at')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('live_sessions', 'cancelled_at')) {
                $table->dateTime('cancelled_at')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('live_sessions', 'report_sales')) {
                $table->unsignedBigInteger('report_sales')->default(0)->after('report_comments');
            }
            if (! Schema::hasColumn('live_sessions', 'report_notes')) {
                $table->text('report_notes')->nullable()->after('report_sales');
            }
            // `scheduled_at`, `currency`, `status`, `report_views`,
            // `report_comments` already exist in Lane B's CREATE.
        });

        Schema::create('live_session_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_session_products');
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropForeign(['creator_user_id']);
            $table->dropColumn([
                'brand_user_id', 'creator_user_id', 'title', 'flat_fee_minor',
                'affiliate_rate_percent', 'promo_code', 'takeover_instructions',
                'started_at', 'completed_at', 'cancelled_at', 'report_sales', 'report_notes',
            ]);
        });
    }
};
