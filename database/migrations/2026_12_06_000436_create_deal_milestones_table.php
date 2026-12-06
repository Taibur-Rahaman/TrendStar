<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('sequence'); // 1 = draft approval 50%, 2 = post + final link 50%
            $table->string('label', 100);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('trigger', 30); // draft_approved|posted
            $table->string('status', 20)->default('pending'); // pending|released_to_hold|held|paid_out|refunded
            $table->timestamp('released_at')->nullable();
            $table->timestamp('hold_release_at')->nullable(); // released_at + 7 days
            $table->timestamp('paid_out_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_milestones');
    }
};
