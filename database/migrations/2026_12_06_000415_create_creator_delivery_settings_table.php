<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_delivery_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->smallInteger('standard_turnaround_days')->default(7);
            $table->smallInteger('rush_turnaround_days')->nullable();
            $table->smallInteger('default_revisions')->default(2);
            $table->string('default_usage_rights', 30)->default('none'); // none|one_month|perpetual
            $table->smallInteger('default_exclusivity_days')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_delivery_settings');
    }
};
