<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('platform', 20); // facebook|instagram|tiktok|youtube|multi
            $table->string('duration_text', 100)->nullable();
            $table->json('deliverables')->nullable();
            $table->smallInteger('delivery_days');
            $table->smallInteger('revisions_included')->default(2);
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('pricing_mode', 20)->default('fixed'); // fixed|starting_from
            $table->string('status', 20)->default('active'); // active|paused|deleted
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_services');
    }
};
