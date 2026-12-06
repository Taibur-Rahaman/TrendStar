<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-deal referral snapshot. Total capped at 10% of deal amount
        // (Profitability §2, locked 2026-12-06 00:08). Locked split: the first
        // referrer gets half of the decaying rate, the position holder gets the
        // remainder up to the 10% total cap (1st deal 5% + 5%; 10th+ 0.5% + 9.5%).
        // Applied rates + amounts are stored explicitly per deal.
        Schema::create('referral_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('brand_profile_id')->constrained()->restrictOnDelete();
            $table->smallInteger('decay_deal_no'); // brand's Nth completed deal
            $table->integer('decaying_rate_bps'); // 1000 on 1st deal … 100 from 10th
            $table->foreignId('first_referrer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('first_referrer_share_minor')->default(0);
            $table->integer('first_referrer_rate_bps')->default(0);
            $table->foreignId('position_holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('position_holder_share_minor')->default(0);
            $table->integer('position_holder_rate_bps')->default(0);
            $table->bigInteger('total_referral_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending'); // pending|paid
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('referral_payout_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['first_referrer_id', 'status']);
            $table->index(['position_holder_id', 'status']);
            $table->index(['brand_profile_id', 'decay_deal_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_ledger');
    }
};
