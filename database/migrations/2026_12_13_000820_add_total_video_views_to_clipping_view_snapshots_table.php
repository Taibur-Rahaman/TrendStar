<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clipping_view_snapshots', function (Blueprint $table) {
            // Second figure (WS-1, plan §5.2): Meta's total_video_views
            // (≥3s plays, video_insights) recorded alongside the public
            // `views` figure. Nullable: YouTube/TikTok provide only one
            // figure, and Meta may not return insights until read_insights
            // is granted. Payout math still reads views_total only
            // (ClippingEarnings untouched); the payout-basis admin setting
            // wires up later (WS-5/WS-6).
            $table->unsignedBigInteger('total_video_views')->nullable()->after('views_total');
        });
    }

    public function down(): void
    {
        Schema::table('clipping_view_snapshots', function (Blueprint $table) {
            $table->dropColumn('total_video_views');
        });
    }
};
