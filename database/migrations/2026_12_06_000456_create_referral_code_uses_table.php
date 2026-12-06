<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One person, one code, one place per brand (signup OR deal, never both).
        Schema::create('referral_code_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_code_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('used_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('used_at_place', 20); // signup|deal
            $table->char('identity_hash', 64); // SHA-256(profile_id + phone + full_name)
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['brand_profile_id', 'identity_hash']);
            $table->unique(['referral_code_id', 'brand_profile_id', 'used_at_place'], 'rcu_code_profile_place_unique'); // short name: auto name (73 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_code_uses');
    }
};
