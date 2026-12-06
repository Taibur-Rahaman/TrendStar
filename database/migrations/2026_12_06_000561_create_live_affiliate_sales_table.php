<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Live Selling affiliate sales.
 * One row per promo-code / link sale made during a live session.
 * The promo code itself is never stored here: publicSummary() must never
 * be able to leak it, so it lives only on the live session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_affiliate_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creator_user_id')->constrained('users');
            $table->unsignedBigInteger('sale_amount_minor');
            $table->unsignedTinyInteger('rate_percent'); // session rate, or the lane default
            $table->unsignedBigInteger('commission_minor'); // sale * rate
            $table->unsignedBigInteger('platform_cut_minor'); // 30% of the commission
            $table->unsignedBigInteger('creator_net_minor'); // commission - cut
            $table->string('currency', 3)->default('BDT');
            $table->dateTime('payout_release_at')->nullable(); // recorded + 7 days
            $table->string('status', 20)->default('in_hold')->index(); // in_hold | released
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_affiliate_sales');
    }
};
