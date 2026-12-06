<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ugc_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('niche', 100);
            $table->integer('duration_seconds')->nullable();
            $table->string('file_path', 500);
            $table->string('thumbnail_path', 500)->nullable();
            $table->bigInteger('nonexclusive_price_minor');
            $table->bigInteger('exclusive_price_minor')->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->string('license_type', 20)->default('non_exclusive'); // non_exclusive|exclusive
            $table->boolean('is_sold_exclusively')->default(false);
            $table->string('status', 20)->default('active'); // active|paused|sold
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugc_listings');
    }
};
