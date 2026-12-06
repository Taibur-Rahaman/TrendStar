<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gifting_trackings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->string('product_name');
            $table->bigInteger('product_value_minor')->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->string('shipment_status', 20)->default('pending'); // pending|shipped|received|posted|no_post|lost
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->string('post_url', 500)->nullable();
            $table->boolean('shortlisted_for_paid')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gifting_trackings');
    }
};
