<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blind reviews: visible only once both sides submitted (or reveal deadline).
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewee_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reviewer_role', 20); // brand|creator
            $table->smallInteger('rating'); // 1-5
            $table->text('body')->nullable();
            $table->boolean('is_visible')->default(false);
            $table->timestamp('visible_at')->nullable();
            $table->boolean('is_removed_by_admin')->default(false);
            $table->foreignId('removed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->unique(['deal_id', 'reviewer_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
