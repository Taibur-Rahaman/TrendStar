<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Seeder scores.
 * One row per creator, recomputed from their shipments on every transition.
 * shortlisted is a stored snapshot of the lane rule (score >= 20 with
 * >= 2 posts); SeederShortlistController reads it, the service owns it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seeder_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->integer('score')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->boolean('shortlisted')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seeder_scores');
    }
};
