<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->string('addon_type', 40); // usage_one_month|usage_perpetual|whitelisting|exclusivity|rush|raw_footage|extra_revision|pinned_comment|bio_link_24h|cross_post
            $table->string('label');
            $table->bigInteger('amount_minor'); // part of deal amount; 30% applies
            $table->char('currency', 3)->default('BDT');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_addons');
    }
};
