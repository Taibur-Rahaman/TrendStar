<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retainers', function (Blueprint $table) {
            $table->id();
            // MERGE (Lane J): profile ids + starts_on/ends_on are nullable —
            // Lane J keys retainers on user ids with starts_at/ends_at dates.
            $table->foreignId('brand_profile_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('creator_profile_id')->nullable()->constrained()->restrictOnDelete();
            $table->smallInteger('duration_months'); // 3|6|12
            $table->bigInteger('monthly_amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->json('deliverables_per_month')->nullable();
            $table->string('exclusivity_category', 100)->nullable();
            $table->date('exclusivity_ends_at')->nullable();
            $table->string('status', 20)->default('active'); // active|paused|completed|cancelled
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->smallInteger('auto_bill_day')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retainers');
    }
};
