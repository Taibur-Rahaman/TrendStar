<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('niche_adjacency', function (Blueprint $table) {
            $table->id();
            $table->string('primary_niche', 100);
            $table->string('adjacent_niche', 100);
            $table->integer('weight_bps')->default(5000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['primary_niche', 'adjacent_niche']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('niche_adjacency');
    }
};
