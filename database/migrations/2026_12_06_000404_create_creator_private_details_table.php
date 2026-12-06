<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_private_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('payout_phone', 20)->nullable();
            $table->timestamp('payout_phone_verified_at')->nullable();
            $table->string('verification_document_path')->nullable();
            $table->string('verification_status', 20)->default('pending'); // pending|verified|rejected
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_private_details');
    }
};
