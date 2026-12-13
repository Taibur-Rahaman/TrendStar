<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WS-2 — OAuth Page-connection flow (final-product plan, DESIGN.md §3).
 *
 * Migration 103: the connected Page behind a SocialAccount.
 *
 * - `page_id` / `page_name`: the Facebook Page whose Page access token is
 *   stored in `access_token` (GET /me/accounts after the long-lived user
 *   token exchange). One row per (user, platform) still holds — the first
 *   granted Page is stored; see MetaOAuthService for the documented limit.
 * - `user_access_token`: the ~60-day long-lived user token, encrypted at
 *   rest like `access_token` (needed to re-list the creator's Pages on a
 *   later re-auth; the Page token itself does not expire when derived
 *   from it). Never logged, never put in session.
 * - `scopes_granted`: permissions Meta reports as granted for the user
 *   token (GET /me/permissions), so the app can tell what was actually
 *   granted instead of assuming the requested list.
 * - `last_error_code` / `last_error_at`: the Graph error that broke the
 *   connection (190 = token invalid/expired), so the UI can show a
 *   "reconnect your Page" state instead of a bare "not connected".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->string('page_id', 64)->nullable()->after('provider_account_id');
            $table->string('page_name')->nullable()->after('page_id');
            $table->text('user_access_token')->nullable()->after('access_token');
            $table->json('scopes_granted')->nullable()->after('token_expires_at');
            $table->string('last_error_code', 20)->nullable()->after('scopes_granted');
            $table->timestamp('last_error_at')->nullable()->after('last_error_code');
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropColumn([
                'page_id',
                'page_name',
                'user_access_token',
                'scopes_granted',
                'last_error_code',
                'last_error_at',
            ]);
        });
    }
};
