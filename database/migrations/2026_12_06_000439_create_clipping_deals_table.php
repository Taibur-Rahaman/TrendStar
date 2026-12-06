<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clipping_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('video_url', 500)->nullable(); // MERGE: Lane F sets it from the campaign's nullable clipping_video_url.
            $table->bigInteger('rate_per_1000_views_minor'); // brand-set, >= category floor
            $table->string('category', 100);
            $table->timestamp('view_window_start')->nullable(); // MERGE: Lane F writes Carbon timestamps, not dates.
            $table->timestamp('view_window_end')->nullable(); // MERGE: Lane F writes Carbon timestamps; start + 30 days.
            $table->bigInteger('views_counted')->default(0);
            $table->bigInteger('earned_amount_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->boolean('fake_view_flagged')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clipping_deals');
    }
};
