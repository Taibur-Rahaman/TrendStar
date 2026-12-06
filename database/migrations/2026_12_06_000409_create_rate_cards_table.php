<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20); // facebook|instagram|tiktok|youtube
            $table->bigInteger('base_amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('pricing_mode', 20)->default('starting_from'); // starting_from|fixed|negotiable
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['creator_profile_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_cards');
    }
};
