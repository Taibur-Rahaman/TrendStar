<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_code', 50); // e.g. BR-1042-EMP-01
            $table->string('full_name');
            $table->string('role_title', 100)->nullable();
            $table->boolean('is_decision_maker')->default(false);
            $table->timestamps();
            $table->unique(['brand_profile_id', 'employee_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_team_members');
    }
};
