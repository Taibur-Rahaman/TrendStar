<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lane B: add the Lane 3 columns Brief 1 does not have.
     * users.name stays canonical — full_name is a nullable extra, no rename.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'full_name')) {
                $table->string('full_name')->nullable();
            }
            if (! Schema::hasColumn('users', 'nickname')) {
                $table->string('nickname', 100)->nullable();
            }
            if (! Schema::hasColumn('users', 'default_mode')) {
                $table->string('default_mode', 20)->default('creator'); // creator|brand
            }
            if (! Schema::hasColumn('users', 'locale')) {
                $table->string('locale', 10)->default('en');
            }
            if (! Schema::hasColumn('users', 'country')) {
                $table->char('country', 2)->default('BD');
            }
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasIndex('users', 'users_full_name_nickname_index')) {
            Schema::table('users', function (Blueprint $table) {
                $table->index(['full_name', 'nickname']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('users', 'users_full_name_nickname_index')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex('users_full_name_nickname_index');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            foreach (['full_name', 'nickname', 'default_mode', 'locale', 'country', 'deleted_at'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
