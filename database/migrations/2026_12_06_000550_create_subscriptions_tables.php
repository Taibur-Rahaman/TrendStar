<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lane H (MERGE REWRITE): Lane B already created `subscriptions` (000450)
 * and `smart_match_scores` (000430), so this migration only ADDS Lane H's
 * columns to those tables and creates the one genuinely new table,
 * `subscription_payments`. All adds are hasColumn-guarded.
 *
 * Lane H's `smart_match_scores` unique(sponsor_user_id, creator_profile_id)
 * is NOT created at DB level: the runner upserts with updateOrCreate, which
 * is idempotent at application level; B's bps columns stay alongside H's
 * 0–100 `score` (the two designs coexist, each side reads its own columns).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'plan')) {
                $table->string('plan', 30)->nullable()->after('user_id'); // brand_pro | creator_boost | sponsor_premium
            }
            if (! Schema::hasColumn('subscriptions', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('plan');
            }
            if (! Schema::hasColumn('subscriptions', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
            if (! Schema::hasColumn('subscriptions', 'cancel_at_period_end')) {
                $table->boolean('cancel_at_period_end')->default(false)->after('ends_at');
            }
            if (! Schema::hasColumn('subscriptions', 'meta')) {
                $table->json('meta')->nullable()->after('cancel_at_period_end'); // ['niche' => 'food', 'price_undecided' => true]
            }
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('BDT');
            $table->string('gateway', 30)->default('stub');
            $table->string('reference', 64)->nullable(); // "stub-…" while the gateway is a stub
            $table->boolean('live')->default(false);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::table('smart_match_scores', function (Blueprint $table) {
            if (! Schema::hasColumn('smart_match_scores', 'sponsor_user_id')) {
                $table->foreignId('sponsor_user_id')->nullable()->constrained('users')->cascadeOnDelete()->after('id');
            }
            if (! Schema::hasColumn('smart_match_scores', 'score')) {
                $table->unsignedTinyInteger('score')->nullable()->after('sponsor_user_id'); // 0–100
            }
            if (! Schema::hasColumn('smart_match_scores', 'group')) {
                $table->string('group', 10)->nullable()->after('score'); // primary | adjacent
            }
            // `badge` already exists in Lane B's CREATE (nullable string 20);
            // `creator_profile_id` already exists there too.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::table('smart_match_scores', function (Blueprint $table) {
            $table->dropForeign(['sponsor_user_id']);
            $table->dropColumn(['sponsor_user_id', 'score', 'group']);
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['plan', 'starts_at', 'ends_at', 'cancel_at_period_end', 'meta']);
        });
    }
};
