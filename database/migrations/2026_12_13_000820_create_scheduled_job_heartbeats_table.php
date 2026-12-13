<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * WS-4 hands-off ops (2026-12-13): scheduler heartbeats.
     *
     * One row per scheduled job (the Artisan signature, e.g.
     * 'trendstar:refresh-clipping-views'). Every scheduled event records
     * success/failure here via ->onSuccess()/->onFailure() in
     * routes/console.php, so trendstar:health-check can tell a dead
     * scheduler (stale / never-ran heartbeat) from a healthy one.
     * No other schema change.
     */
    public function up(): void
    {
        Schema::create('scheduled_job_heartbeats', function (Blueprint $table) {
            $table->string('job')->primary();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_job_heartbeats');
    }
};
