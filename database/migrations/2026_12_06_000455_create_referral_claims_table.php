<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('claimant_user_id')->constrained('users')->restrictOnDelete();
            $table->string('claim_type', 20)->nullable(); // MERGE: Lane G claims carry no place; nullable.
            $table->string('status', 20)->default('pending'); // pending|verified|rejected|superseded
            $table->foreignId('verified_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('source_attribution_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['brand_profile_id', 'claimant_user_id', 'claim_type'], 'referral_claims_profile_user_type_unique'); // short name: auto name (67 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_claims');
    }
};
