<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenge_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_pool_id')->constrained()->cascadeOnDelete();
            // MERGE (Lane I): creator_profile_id is nullable — Lane I entries
            // carry creator_user_id, not a profile id.
            $table->foreignId('creator_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('video_url', 500)->nullable();
            $table->bigInteger('views_counted')->default(0);
            $table->smallInteger('rank_position')->nullable();
            $table->bigInteger('prize_amount_minor')->nullable();
            $table->bigInteger('participation_amount_minor')->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->string('payout_status', 20)->default('pending'); // pending|held|released|paid
            $table->timestamps();
            $table->unique(['challenge_pool_id', 'creator_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_entries');
    }
};
