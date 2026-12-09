<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard UI redesign: per-user favourite nav items. A star toggle on
 * each sidebar row adds or removes the item; the favourites pill row under
 * the top bar shows the saved set. Keys are the stable nav keys from the
 * app shell (dashboard, discover, campaigns, messages, wallet, profile,
 * verification, support, disputes, invite). No tracking of usage: when a
 * user has no saved rows, the shell falls back to the default set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_nav_favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nav_key', 40);
            $table->timestamps();

            $table->unique(['user_id', 'nav_key']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_nav_favourites');
    }
};
