<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Where did you hear?" — mandatory at signup + first deal.
        // Admin-readable ONLY. The answer is never visible afterwards.
        Schema::create('source_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('context', 20); // signup|first_deal|first_chat|deal_close
            $table->string('source', 30); // friend|facebook|google|other
            $table->string('referrer_full_name')->nullable();
            $table->string('referrer_nickname', 100)->nullable();
            $table->string('referrer_phone', 20)->nullable();
            $table->char('referrer_phone_hash', 64)->nullable();
            $table->string('referral_code_used', 50)->nullable();
            $table->foreignId('matched_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('answered_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_attributions');
    }
};
