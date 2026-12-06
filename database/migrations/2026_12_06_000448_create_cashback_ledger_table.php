<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashback_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_creator_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('creator_profile_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->smallInteger('deal_no_in_month');
            $table->bigInteger('cashback_minor'); // 0 for 1st deal, else 10% of share
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending'); // pending|paid
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashback_ledger');
    }
};
