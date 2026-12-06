<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('payable_type', 40); // deal|subscription|challenge_pool
            $table->bigInteger('payable_id');
            $table->string('gateway', 30); // sslcommerz|aamarpay|paystation|payoneer|swift|paddle|polar|bkash|nagad|manual
            $table->string('gateway_ref')->nullable();
            $table->bigInteger('amount_minor');
            $table->bigInteger('gateway_fee_minor')->default(0); // paid by brand, separately
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending'); // pending|succeeded|failed|refunded
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['payable_type', 'payable_id']);
            $table->index('gateway_ref');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
