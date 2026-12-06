<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenge_pools', function (Blueprint $table) {
            $table->id();
            // MERGE (Lane I): campaign_id is nullable — Lane I pools are
            // brand-based and carry no campaign. The unique stays, so one
            // pool per campaign still holds for campaign-linked pools.
            $table->foreignId('campaign_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('pool_amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('hashtag', 100)->nullable();
            $table->string('theme')->nullable();
            $table->smallInteger('max_participants')->default(20);
            $table->timestamp('result_announced_at')->nullable();
            $table->string('status', 20)->default('open'); // open|judging|announced|paid_out
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_pools');
    }
};
