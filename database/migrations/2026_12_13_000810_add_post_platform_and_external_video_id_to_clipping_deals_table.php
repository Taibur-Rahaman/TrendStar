<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Facebook view fetch (2026-12-13, DESIGN.md §8.1).
     *
     * `post_platform` + `external_video_id` persist the platform + video ID
     * resolved from the creator's pasted post link (see
     * App\Domain\Clipping\VideoUrlResolver). Both nullable: links that
     * cannot be resolved offline (short links, /posts/<id>, non-video
     * URLs) keep the opaque `post_url` exactly as before, with these NULL.
     * No other schema change.
     */
    public function up(): void
    {
        Schema::table('clipping_deals', function (Blueprint $table) {
            $table->string('post_platform', 20)->nullable()->after('post_url');
            $table->string('external_video_id', 255)->nullable()->after('post_platform');
        });
    }

    public function down(): void
    {
        Schema::table('clipping_deals', function (Blueprint $table) {
            $table->dropColumn(['post_platform', 'external_video_id']);
        });
    }
};
