<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique(); // brand_pro|creator_boost|sponsor_premium_niche
            $table->string('name', 100);
            $table->bigInteger('price_minor')->nullable(); // NULL = TBD (sponsor premium — do not guess)
            $table->char('currency', 3)->default('BDT');
            $table->string('billing_period', 20)->default('monthly');
            $table->json('perks')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
