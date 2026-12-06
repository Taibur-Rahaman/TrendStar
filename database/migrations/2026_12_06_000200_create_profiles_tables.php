<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One account, two roles. A user may have a creator profile, a brand profile, or both.
 * Private fields (phone, email, payout numbers) stay on users / payout tables and are
 * never rendered on public profile pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('nickname')->nullable();
            $table->string('bio', 280)->nullable();
            $table->string('category', 40)->index();      // beauty, food, tech, fashion ...
            $table->string('niche_label', 80)->nullable();  // "Beauty & skincare"
            $table->string('city', 60)->nullable();
            $table->json('platforms')->nullable();          // ["instagram","facebook"]
            $table->string('photo_path')->nullable();       // real photo once uploaded
            $table->unsignedBigInteger('avg_views')->default(0); // average of the last 10 posts
            $table->decimal('engagement_rate', 5, 2)->default(0);
            $table->decimal('rating', 2, 1)->default(0);
            $table->unsignedInteger('completed_deals')->default(0);
            $table->unsignedTinyInteger('trend_score')->default(0);
            $table->unsignedBigInteger('starting_rate_minor')->default(0); // poisha / cents
            $table->string('currency', 3)->default('BDT');
            $table->string('verification', 20)->default('none'); // none | claimed | bio_code | connected
            $table->boolean('is_available')->default(true);
            $table->date('booked_until')->nullable();
            $table->string('sample_duration', 8)->nullable(); // shown on the portfolio thumbnail
            $table->timestamps();
        });

        Schema::create('brand_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('company_name');
            $table->string('category', 40)->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_profiles');
        Schema::dropIfExists('creator_profiles');
    }
};
