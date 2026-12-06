<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trend_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->nullable()->constrained()->nullOnDelete(); // MERGE: Lane K scores are keyed on user ids; no profile id is supplied
            $table->foreignId('brand_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('score')->default(0);
            $table->integer('views_per_taka_bps')->default(0);
            $table->integer('on_time_delivery_bps')->default(0);
            $table->integer('revision_rate_bps')->default(0);
            $table->integer('fake_view_flags')->default(0);
            $table->integer('deals_counted')->default(0);
            $table->timestamp('computed_at')->useCurrent();
            $table->timestamps();
            $table->index(['creator_profile_id', 'brand_profile_id', 'computed_at'], 'trend_scores_profiles_computed_idx'); // short name: auto name (66 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trend_scores');
    }
};
