<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referral columns on Brief 1 tables. Renumbered to 000541 (see
 * 000540 header — the original 000401 number is not reused).
 *
 * brand_profiles: who brought the brand in (raw code as typed at
 * signup), the two current partners, and when the current partner
 * arrangement started. Deals: the partner snapshot taken at creation
 * (frozen — later partner changes never rewrite a deal) plus the
 * snapshot payload. users: nickname, used for fuzzy name matching.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('brand_profiles', 'referred_by')) {
                $table->string('referred_by', 32)->nullable();
            }
            if (! Schema::hasColumn('brand_profiles', 'current_first_referrer_user_id')) {
                $table->foreignId('current_first_referrer_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('brand_profiles', 'current_position_holder_user_id')) {
                $table->foreignId('current_position_holder_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('brand_profiles', 'partner_since')) {
                $table->timestamp('partner_since')->nullable();
            }
        });

        // users.nickname already added by Lane B 000400 — dropped here.
        Schema::table('deals', function (Blueprint $table) {
            if (! Schema::hasColumn('deals', 'referral_first_user_id')) {
                $table->foreignId('referral_first_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'referral_position_user_id')) {
                $table->foreignId('referral_position_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('deals', 'referral_snapshot')) {
                $table->json('referral_snapshot')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropForeign(['referral_first_user_id']);
            $table->dropForeign(['referral_position_user_id']);
            $table->dropColumn(['referral_first_user_id', 'referral_position_user_id', 'referral_snapshot']);
        });

        Schema::table('brand_profiles', function (Blueprint $table) {
            $table->dropForeign(['current_first_referrer_user_id']);
            $table->dropForeign(['current_position_holder_user_id']);
            $table->dropColumn(['referred_by', 'current_first_referrer_user_id', 'current_position_holder_user_id', 'partner_since']);
        });
    }
};
