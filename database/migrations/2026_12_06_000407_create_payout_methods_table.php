<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // bkash|nagad|bank|paypal|wise|crypto_usdt
            $table->string('label', 100)->nullable();
            $table->string('account_ref'); // encrypted at rest (app layer)
            $table->char('account_ref_hash', 64); // SHA-256 of normalised ref
            $table->char('currency', 3)->default('BDT');
            $table->boolean('is_verified')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'type', 'account_ref_hash']);
            $table->index('account_ref_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_methods');
    }
};
