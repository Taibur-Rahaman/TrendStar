<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_creators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creator_profile_id')->constrained()->restrictOnDelete();
            $table->integer('split_bps'); // splits sum to 10000
            $table->bigInteger('share_amount_minor');
            $table->bigInteger('platform_cut_minor'); // 30% of this share
            $table->bigInteger('cashback_minor')->default(0);
            $table->char('currency', 3)->default('BDT'); // Denormalised from deals.currency — every money column needs its currency (Lane B fix).
            $table->string('status', 20)->default('active'); // active|removed
            $table->timestamps();
            $table->unique(['deal_id', 'creator_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_creators');
    }
};
