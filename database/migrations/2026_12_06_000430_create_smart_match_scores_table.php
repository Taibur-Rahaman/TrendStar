<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Local rule-based scoring only — no paid AI API (plan, AI §, locked 00:12).
        Schema::create('smart_match_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('brand_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->integer('niche_match_bps')->default(0);
            $table->integer('audience_match_bps')->default(0);
            $table->integer('performance_bps')->default(0);
            $table->integer('total_score')->default(0);
            $table->string('badge', 20)->nullable(); // top|premium
            $table->timestamp('computed_at')->useCurrent();
            $table->timestamps();
            $table->index(['campaign_id', 'total_score']);
            $table->index(['brand_profile_id', 'creator_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_match_scores');
    }
};
