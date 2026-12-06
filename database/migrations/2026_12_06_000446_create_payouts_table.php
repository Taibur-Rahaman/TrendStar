<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('deal_creator_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('payout_method_id')->nullable()->constrained()->nullOnDelete(); // MERGE: Lane C creates queued payouts before any method exists; DealPayoutController attaches the method later.
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('held'); // held|ready|processing|paid|failed|blocked
            $table->timestamp('hold_release_at'); // approved_at + 7 days
            $table->timestamp('bio_recheck_passed_at')->nullable();
            $table->string('gateway_ref')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'hold_release_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
