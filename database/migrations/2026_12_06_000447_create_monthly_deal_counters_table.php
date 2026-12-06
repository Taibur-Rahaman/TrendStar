<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cashback counter: 1st completed deal of the calendar month = no
        // cashback; 2nd deal onward = 10% back. Resets monthly.
        Schema::create('monthly_deal_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM (Asia/Dhaka)
            $table->integer('completed_deals')->default(0);
            $table->bigInteger('cashback_paid_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->timestamps();
            $table->unique(['creator_profile_id', 'month', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_deal_counters');
    }
};
