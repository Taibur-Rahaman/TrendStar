<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('category', 30); // deal|campaign|payment|creator|other
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('creator_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('priority', 20)->default('medium'); // low|medium|high|urgent
            $table->string('status', 30)->default('open'); // open|in_progress|waiting_on_brand|waiting_on_creator|resolved|closed
            $table->foreignId('assigned_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['brand_profile_id', 'status']);
            $table->index('deal_id');
            $table->index('campaign_id');
            $table->index(['status', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_issues');
    }
};
