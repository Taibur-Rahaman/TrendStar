<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            // MERGE (Lane I): session_type is nullable — Lane I's service
            // never sets it (it books by deal, not by type).
            $table->string('session_type', 20)->nullable(); // live_selling|page_takeover
            $table->timestamp('scheduled_at');
            $table->integer('duration_minutes')->nullable();
            $table->json('product_list')->nullable();
            $table->string('page_url', 500)->nullable();
            $table->bigInteger('report_views')->default(0);
            $table->bigInteger('report_comments')->default(0);
            $table->bigInteger('report_sales_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->string('status', 20)->default('scheduled'); // scheduled|live|completed|cancelled
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_sessions');
    }
};
