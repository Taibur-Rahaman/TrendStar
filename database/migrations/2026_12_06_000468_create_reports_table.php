<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reportable_type', 50); // creator_profile|campaign|message|review|deal
            $table->bigInteger('reportable_id');
            $table->string('reason', 500); // MERGE: Lane C free-text reason (max 500); Lane B enum values still fit.
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open'); // open|reviewing|actioned|dismissed
            $table->foreignId('handled_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->index(['reportable_type', 'reportable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
