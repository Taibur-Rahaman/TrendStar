<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            // MERGE (Lane J): deliverable_type is nullable — Lane J's
            // deliverables are title-based and set neither type nor
            // deliverable_type (the C-merge saving() bridge mirrors them
            // when either is present).
            $table->string('deliverable_type', 40)->nullable();
            $table->string('platform', 20)->nullable(); // MERGE: Lane C creates deliverables with platform null at hire.
            $table->string('title')->nullable();
            $table->string('draft_file_path', 500)->nullable();
            $table->smallInteger('draft_round')->default(1); // 1-2 free, 3+ charged
            $table->string('review_status', 20)->default('awaiting_draft'); // awaiting_draft|in_review|revision_requested|approved|auto_approved|posted
            $table->timestamp('review_due_at')->nullable(); // draft upload + 72h (or campaign auto_approve_hours)
            $table->timestamp('auto_approve_at')->nullable(); // draft upload + 48h if unflagged (C5: distinct from the 72h review window).
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->string('final_post_url', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_deliverables');
    }
};
