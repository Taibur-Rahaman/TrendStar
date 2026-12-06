<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ugc_licenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('ugc_listing_id')->constrained()->restrictOnDelete();
            $table->string('license_type', 20); // non_exclusive|exclusive
            $table->timestamp('file_delivered_at')->nullable();
            $table->string('download_url', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ugc_licenses');
    }
};
