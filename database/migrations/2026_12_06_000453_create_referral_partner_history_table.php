<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_partner_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('partner_role', 20); // first_referrer|position_holder
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->foreignId('changed_by_admin_id')->constrained('admins')->restrictOnDelete();
            $table->string('change_reason')->nullable();
            $table->timestamps();
            $table->index(['brand_profile_id', 'partner_role', 'from_date'], 'rph_profile_role_from_date_idx'); // short name: auto name (70 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_partner_history');
    }
};
