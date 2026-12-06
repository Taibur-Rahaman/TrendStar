<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_user_id')->constrained('users')->restrictOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->bigInteger('total_minor');
            $table->char('currency', 3)->default('BDT');
            $table->foreignId('payout_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending|paid|failed
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_payouts');
    }
};
