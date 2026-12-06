<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One-time enrolment bonus for the first referrer — amount TBD (schema.md Q2).
        Schema::create('enrollment_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('first_referrer_id')->constrained('users')->restrictOnDelete();
            $table->bigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->string('trigger', 30)->default('first_deal_completed');
            $table->string('status', 20)->default('pending'); // pending|paid|void
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_bonuses');
    }
};
