<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_stat_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_social_account_id')->nullable()->constrained()->nullOnDelete(); // MERGE: Lane K snapshots are keyed on social_account_id; no B-side account exists for those rows
            $table->date('snapshot_date');
            $table->bigInteger('followers')->default(0);
            $table->bigInteger('views_last_30d')->default(0);
            $table->bigInteger('avg_views')->default(0);
            $table->integer('engagement_rate_bps')->default(0);
            $table->bigInteger('views_prev_30d')->default(0);
            $table->smallInteger('data_lag_hours')->nullable();
            $table->string('source', 20)->default('api'); // api|manual_verified
            $table->timestamps();
            $table->unique(['connected_social_account_id', 'snapshot_date'], 'sss_account_snapshot_date_unique'); // short name: auto name (70 chars) exceeds MariaDB 64-char limit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_stat_snapshots');
    }
};
