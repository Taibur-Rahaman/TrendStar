<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Batch 2 — Scope B: DB-level unique indexes the merge skipped in favour
 * of application-level enforcement (MERGE-REPORT.md, "DB-level unique
 * constraints that duplicate application-level enforcement were skipped").
 *
 * Each unique mirrors a rule the services already enforce in code
 * (updateOrCreate / firstOrCreate / pre-check), so the index is a safety
 * net, not a behaviour change. Every pair column is nullable on at least
 * one side: in both MySQL/MariaDB and SQLite a unique index treats NULLs
 * as distinct, so legacy rows keyed on the *other* naming set (profile
 * ids / connected_social_account_id) with NULL user-side ids are unaffected
 * — proven by DatabaseUniquesTest::test_nulls_do_not_collide.
 *
 * Index names are explicit and short: MariaDB caps identifiers at 64 chars
 * (the merge already hit this once).
 */
return new class extends Migration
{
    public function up(): void
    {
        // H — one Smart Match score per sponsor per creator (SmartMatchRunner
        // updateOrCreates on sponsor_user_id + creator_profile_id).
        Schema::table('smart_match_scores', function (Blueprint $table) {
            $table->unique(['sponsor_user_id', 'creator_profile_id'], 'sms_sponsor_creator_unique');
        });

        // I — one entry per creator per pool. Pool FK is `challenge_pool_id`
        // (ChallengeEntry::pool / challengePool); Lane I keys entries on
        // `creator_user_id` (ChallengeService::submitEntry pre-checks it).
        // The pre-existing unique(challenge_pool_id, creator_profile_id)
        // stays: Lane I rows carry creator_profile_id NULL, so it is inert
        // for them.
        Schema::table('challenge_entries', function (Blueprint $table) {
            $table->unique(['challenge_pool_id', 'creator_user_id'], 'ce_pool_creator_unique');
        });

        // J — one promo code per creator per campaign (AffiliateTracker::
        // issueCode returns the existing code when one is present).
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->unique(['creator_user_id', 'campaign_id'], 'pc_creator_campaign_unique');
        });

        // J — one trusted-pair row per brand/creator (TrustedPairService::
        // recordSuccessfulDeal firstOrCreates on the pair).
        Schema::table('trusted_pairs', function (Blueprint $table) {
            $table->unique(['brand_user_id', 'creator_user_id'], 'tp_brand_creator_unique');
        });

        // K — one stat snapshot per social account per day (NightlySnapshot
        // Service skips days already snapshotted).
        Schema::table('social_stat_snapshots', function (Blueprint $table) {
            $table->unique(['social_account_id', 'snapshot_date'], 'sss_account_date_unique');
        });

        // K — one TrendScore row per brand/creator pair (TrendScoreService::
        // refreshForPair updateOrCreates on the pair).
        Schema::table('trend_scores', function (Blueprint $table) {
            $table->unique(['brand_user_id', 'creator_user_id'], 'ts_brand_creator_unique');
        });
    }

    public function down(): void
    {
        // MariaDB error 1553 fix (L17): a unique index that backs a foreign
        // key cannot be dropped while the FK exists. Five of the six uniques
        // are the ONLY index on their leftmost (FK) column, so each FK is
        // dropped first and re-added verbatim afterwards — down() removes
        // only what up() added. challenge_entries is the exception: its
        // challenge_pool_id FK is already backed by the pre-existing
        // (challenge_pool_id, creator_profile_id) unique, so its new unique
        // drops cleanly with no FK dance.
        Schema::table('trend_scores', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropUnique('ts_brand_creator_unique');
        });
        Schema::table('trend_scores', function (Blueprint $table) {
            $table->foreign('brand_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('social_stat_snapshots', function (Blueprint $table) {
            $table->dropForeign(['social_account_id']);
            $table->dropUnique('sss_account_date_unique');
        });
        Schema::table('social_stat_snapshots', function (Blueprint $table) {
            $table->foreign('social_account_id')->references('id')->on('social_accounts')->cascadeOnDelete();
        });
        Schema::table('trusted_pairs', function (Blueprint $table) {
            $table->dropForeign(['brand_user_id']);
            $table->dropUnique('tp_brand_creator_unique');
        });
        Schema::table('trusted_pairs', function (Blueprint $table) {
            $table->foreign('brand_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropForeign(['creator_user_id']);
            $table->dropUnique('pc_creator_campaign_unique');
        });
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->foreign('creator_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('challenge_entries', function (Blueprint $table) {
            $table->dropUnique('ce_pool_creator_unique');
        });
        Schema::table('smart_match_scores', function (Blueprint $table) {
            $table->dropForeign(['sponsor_user_id']);
            $table->dropUnique('sms_sponsor_creator_unique');
        });
        Schema::table('smart_match_scores', function (Blueprint $table) {
            $table->foreign('sponsor_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
