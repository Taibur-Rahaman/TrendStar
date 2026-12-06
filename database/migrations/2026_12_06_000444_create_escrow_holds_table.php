<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escrow_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('held'); // held|in_payout_hold|released|refunded|disputed
            $table->timestamp('held_at')->useCurrent();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('hold_release_at')->nullable(); // approved_at + 7 days
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'hold_release_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escrow_holds');
    }
};
