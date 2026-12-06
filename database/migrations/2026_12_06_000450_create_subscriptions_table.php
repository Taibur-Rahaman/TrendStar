<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No commission / referral on subscription fees — full amount is TrendStar's.
        // MERGE (Lane H): subscription_plan_id + current_period_end are
        // nullable — Lane H's config-driven service subscribes by plan string
        // (plan/starts_at/ends_at) and never creates a plan row.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active'); // active|past_due|cancelled|expired
            $table->timestamp('started_at')->useCurrent();
            $table->date('current_period_end')->nullable();
            $table->string('gateway', 30)->nullable(); // paddle|polar|sslcommerz|paystation
            $table->string('gateway_subscription_ref')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
