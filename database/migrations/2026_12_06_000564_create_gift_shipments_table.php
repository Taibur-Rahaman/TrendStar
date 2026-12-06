<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lane I — Gifting / Seeding shipments.
 * Product only: no cash, no Deal, no escrow. A shipment walks the legal
 * steps pending -> shipped -> received -> posted / no_post / lost, and a
 * posted shipment must carry the post URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_user_id')->constrained('users');
            $table->foreignId('creator_user_id')->constrained('users');
            $table->string('product_name');
            $table->unsignedBigInteger('product_value_minor')->nullable(); // declared value only, never paid
            $table->string('currency', 3)->default('BDT');
            $table->string('status', 20)->default('pending')->index(); // pending | shipped | received | posted | no_post | lost
            $table->string('post_url', 500)->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_shipments');
    }
};
