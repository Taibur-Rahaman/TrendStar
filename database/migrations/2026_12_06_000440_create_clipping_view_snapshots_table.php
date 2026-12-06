<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clipping_view_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clipping_deal_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->useCurrent();
            $table->bigInteger('views_total');
            $table->string('source', 20)->default('api'); // api|manual
            $table->timestamps();
            $table->index(['clipping_deal_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clipping_view_snapshots');
    }
};
