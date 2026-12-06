<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Promo-code sales (Triple Pay leg 3). promo_code_id is internal only —
        // order history shows only the final amount, never the code.
        Schema::create('affiliate_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('live_session_id')->nullable()->constrained()->nullOnDelete();
            // MERGE (Lane J): brand_profile_id + sale_amount_minor are
            // nullable — Lane J records sales by creator_user_id/campaign_id
            // with sale_minor, and never sets a brand profile.
            $table->foreignId('brand_profile_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('sale_amount_minor')->nullable();
            $table->bigInteger('commission_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending'); // pending|confirmed|paid|refunded
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_sales');
    }
};
