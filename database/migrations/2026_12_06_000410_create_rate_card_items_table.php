<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_card_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->string('deliverable_type', 40); // dedicated_reel|feed_post|story_frame|carousel|shorts|shoutout|midroll_integration|dedicated_long_video
            $table->integer('multiplier_bps'); // basis points, e.g. 10000 = 1.0x
            $table->bigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->boolean('is_offered')->default(true);
            $table->timestamps();
            $table->unique(['rate_card_id', 'deliverable_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_card_items');
    }
};
