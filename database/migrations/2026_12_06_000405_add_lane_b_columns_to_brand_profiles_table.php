<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 brand columns Brief 1 does not have, including
     * the hidden referral fields (Admin-visible only, never in brand UI).
     * Referral decay is per-brand: partner change NEVER resets it.
     */
    public function up(): void
    {
        Schema::table('brand_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('brand_profiles', 'industry')) {
                $table->string('industry', 100)->nullable();
            }
            if (! Schema::hasColumn('brand_profiles', 'about')) {
                $table->text('about')->nullable();
            }
            if (! Schema::hasColumn('brand_profiles', 'is_pro')) {
                $table->boolean('is_pro')->default(false);
            }
            if (! Schema::hasColumn('brand_profiles', 'referred_by_user_id')) {
                $table->foreignId('referred_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            }
            if (! Schema::hasColumn('brand_profiles', 'current_referral_partner_id')) {
                $table->foreignId('current_referral_partner_id')->nullable()->constrained('users')->restrictOnDelete();
            }
            if (! Schema::hasColumn('brand_profiles', 'partner_since')) {
                $table->date('partner_since')->nullable();
            }
            if (! Schema::hasColumn('brand_profiles', 'referral_decay_deals_completed')) {
                $table->integer('referral_decay_deals_completed')->default(0);
            }
            if (! Schema::hasColumn('brand_profiles', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        try {
            Schema::table('brand_profiles', function (Blueprint $table) {
                $table->dropForeign(['referred_by_user_id']);
                $table->dropForeign(['current_referral_partner_id']);
            });
        } catch (\Throwable) {
            // SQLite may not hold these as named constraints; the column drop below still runs.
        }

        Schema::table('brand_profiles', function (Blueprint $table) {
            foreach (['industry', 'about', 'is_pro', 'referred_by_user_id', 'current_referral_partner_id', 'partner_since', 'referral_decay_deals_completed', 'deleted_at'] as $column) {
                if (Schema::hasColumn('brand_profiles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
