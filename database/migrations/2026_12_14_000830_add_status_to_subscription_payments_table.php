<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WS-3 subscription-billing hardening (G1 groundwork).
 *
 * subscription_payments gains an explicit outcome: status
 * 'succeeded'|'failed' (existing rows are all recorded charges, so the
 * default 'succeeded' is correct for them), and subscription_id becomes
 * nullable so a FAILED subscribe attempt can be recorded before any
 * subscription exists (the plan and failure reason ride in meta).
 * Additive only: no column is dropped or narrowed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('subscription_payments', 'status')) {
                $table->string('status', 20)->default('succeeded')->after('live'); // succeeded|failed
            }
            $table->foreignId('subscription_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Failed-subscribe rows have no subscription; they cannot survive
        // restoring the NOT NULL constraint, so remove them first.
        Schema::getConnection()->table('subscription_payments')
            ->whereNull('subscription_id')->delete();

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable(false)->change();
            if (Schema::hasColumn('subscription_payments', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
