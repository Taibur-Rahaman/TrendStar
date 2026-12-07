<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 2 (Scope B): Admin SoftDeletes.
 *
 * The admins table was created without a deleted_at column, so the
 * SoftDeletes trait could not be added to the Admin model (see
 * MERGE-REPORT.md: "Admin SoftDeletes skipped"). This migration adds the
 * column to the already-deployed table; the original create migration is
 * left untouched because the live site has already run 91 tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            if (! Schema::hasColumn('admins', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            if (Schema::hasColumn('admins', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
