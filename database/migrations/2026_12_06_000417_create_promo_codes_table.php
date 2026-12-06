<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Creator-owned affiliate/promo codes. The code itself is never shown
        // in order history — only the final amount (plan, International Add-ons §2).
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            // MERGE (Lane J): creator_profile_id is nullable — Lane J's
            // promo codes are keyed on creator_user_id + campaign_id.
            $table->foreignId('creator_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 50)->unique();
            $table->integer('commission_bps'); // sales commission rate (TBD — see schema.md Q9)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_codes');
    }
};
