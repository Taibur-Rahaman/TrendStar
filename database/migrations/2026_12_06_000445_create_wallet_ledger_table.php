<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only. No updated_at, no soft delete. Corrections are reversal rows.
        Schema::create('wallet_ledger', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 10); // in|out
            $table->string('kind', 40); // escrow_deposit|platform_cut|cashback|referral_first|referral_position|creator_payout|referral_payout|refund|subscription_fee|adjustment
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->bigInteger('balance_after_minor');
            $table->string('reference_type', 40)->nullable();
            $table->bigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'currency', 'created_at']);
            $table->index(['deal_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_ledger');
    }
};
