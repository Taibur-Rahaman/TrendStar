<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connected_social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20); // facebook_page|instagram|tiktok|youtube
            $table->string('handle');
            $table->string('external_id')->nullable();
            $table->text('access_token_encrypted')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->text('refresh_token_encrypted')->nullable();
            $table->boolean('is_business_or_creator')->default(false);
            $table->string('status', 20)->default('connected'); // connected|disconnected|token_expired
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamps();
            $table->unique(['creator_profile_id', 'platform', 'handle'], 'csa_profile_platform_handle_unique'); // short name: auto name (67 chars) exceeds MariaDB 64-char identifier limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connected_social_accounts');
    }
};
