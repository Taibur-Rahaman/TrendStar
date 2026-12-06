<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_pairs', function (Blueprint $table) {
            $table->id();
            // MERGE (Lane J): profile ids are nullable — Lane J keys pairs
            // on brand_user_id + creator_user_id.
            $table->foreignId('brand_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('creator_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->integer('successful_deals')->default(0);
            $table->boolean('is_trusted')->default(false);
            $table->timestamp('trusted_since')->nullable();
            $table->foreignId('last_deal_id')->nullable()->constrained('deals')->nullOnDelete();
            $table->bigInteger('total_spent_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->timestamps();
            $table->unique(['brand_profile_id', 'creator_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_pairs');
    }
};
