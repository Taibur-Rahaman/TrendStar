<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brief 8a (#71-73): admin ban / suspend / hold.
 *   banned    — indefinite, login blocked
 *   suspended — login blocked until moderation_until, lifts by itself
 *   held      — can log in and look, cannot post/apply/hire, payouts not released
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'moderation_status')) {
                $table->string('moderation_status', 12)->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'moderation_reason')) {
                $table->string('moderation_reason', 500)->nullable();
            }
            if (! Schema::hasColumn('users', 'moderation_until')) {
                $table->timestamp('moderation_until')->nullable();
            }
            if (! Schema::hasColumn('users', 'moderated_at')) {
                $table->timestamp('moderated_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'moderated_by_admin_id')) {
                $table->foreignId('moderated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['moderated_by_admin_id']);
            $table->dropIndex(['moderation_status']);
            $table->dropColumn(['moderation_status', 'moderation_reason', 'moderation_until', 'moderated_at', 'moderated_by_admin_id']);
        });
    }
};
