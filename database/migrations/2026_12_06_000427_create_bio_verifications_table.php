<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bio-code proof of control (NOT KYC). Code 15 min valid, max 10 checks.
        // Re-check every 90 days + before first payout. Store only a hash of
        // the code in production (see schema.md Q17).
        Schema::create('bio_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('handle');
            $table->string('method', 30); // bio_code|bio_link|business_email|video_comment|screenshot_manual
            $table->string('screenshot_path')->nullable(); // MERGE: Lane D submitProof + admin-verify test write this; no lane created the column
            $table->string('checked_via', 30)->nullable(); // MERGE: Lane D submitProof writes this (e.g. screenshot_manual)
            $table->char('code_hash', 64); // SHA-256 of the one-time bio code; the plain code is shown once at issuance and never stored (Lane B fix).
            $table->string('status', 20)->default('pending'); // pending|verified|failed|expired|revoked
            $table->string('badge', 20)->default('claimed'); // claimed|verified_bio|connected
            $table->smallInteger('checks_used')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('recheck_due_at')->nullable();
            $table->foreignId('checked_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->index('recheck_due_at');
            $table->index(['creator_profile_id', 'platform', 'handle', 'status'], 'bio_verif_profile_platform_handle_status_idx'); // short name: auto name (65 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_verifications');
    }
};
