<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MERGE REWRITE (Lane C, 2026-12-06): Lane B (000400-000470) already CREATEs
 * all 12 tables below, so this migration only ADDs the Lane C columns that
 * Lane B's definitions lack (guarded by hasColumn). Lane C code/tests use
 * the C column names, so both naming sets coexist; the merged models mirror
 * values between them (see app/Models/* booted() bridges).
 * Dropped vs Lane C original: the 12 Schema::create blocks (duplicates of
 * Lane B) and the deals ALTER (Lane B 000433 already adds addons_amount_minor,
 * gateway_fee_minor, milestone_mode, guarantee_applies and posted_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deal_addons', function (Blueprint $table) {
            if (! Schema::hasColumn('deal_addons', 'code')) {
                $table->string('code', 40)->index();
            }
        });

        Schema::table('deal_milestones', function (Blueprint $table) {
            if (! Schema::hasColumn('deal_milestones', 'title')) {
                $table->string('title')->nullable();
            }
            if (! Schema::hasColumn('deal_milestones', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0);
            }
        });

        Schema::table('deal_deliverables', function (Blueprint $table) {
            if (! Schema::hasColumn('deal_deliverables', 'type')) {
                $table->string('type', 40)->default('reel');
            }
            if (! Schema::hasColumn('deal_deliverables', 'quantity')) {
                $table->unsignedInteger('quantity')->default(1);
            }
            if (! Schema::hasColumn('deal_deliverables', 'caption')) {
                $table->text('caption')->nullable();
            }
            if (! Schema::hasColumn('deal_deliverables', 'status')) {
                $table->string('status', 20)->default('pending');
            }
            if (! Schema::hasColumn('deal_deliverables', 'file_path')) {
                $table->string('file_path')->nullable();
            }
            if (! Schema::hasColumn('deal_deliverables', 'final_url')) {
                $table->string('final_url')->nullable();
            }
            if (! Schema::hasColumn('deal_deliverables', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
            if (! Schema::hasColumn('deal_deliverables', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
        });

        Schema::table('messages', function (Blueprint $table) {
            if (! Schema::hasColumn('messages', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('messages', 'is_flagged')) {
                $table->boolean('is_flagged')->default(false);
            }
        });

        Schema::table('reports', function (Blueprint $table) {
            if (! Schema::hasColumn('reports', 'deal_id')) {
                $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'message_id')) {
                $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('reports', 'reporter_id')) {
                $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('escrow_holds', function (Blueprint $table) {
            if (! Schema::hasColumn('escrow_holds', 'release_at')) {
                $table->timestamp('release_at')->nullable();
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'deal_id')) {
                $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'reference')) {
                $table->string('reference', 80)->nullable();
            }
            if (! Schema::hasColumn('payments', 'fee_minor')) {
                $table->unsignedBigInteger('fee_minor')->default(0);
            }
        });

        Schema::table('payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('payouts', 'deal_milestone_id')) {
                $table->foreignId('deal_milestone_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('payouts', 'released_at')) {
                $table->timestamp('released_at')->nullable();
            }
            if (! Schema::hasColumn('payouts', 'paid_out_at')) {
                $table->timestamp('paid_out_at')->nullable();
            }
        });

        Schema::table('wallet_ledger', function (Blueprint $table) {
            if (! Schema::hasColumn('wallet_ledger', 'balance_minor')) {
                $table->bigInteger('balance_minor')->nullable();
            }
            if (! Schema::hasColumn('wallet_ledger', 'reference')) {
                $table->string('reference', 80)->nullable();
            }
            if (! Schema::hasColumn('wallet_ledger', 'updated_at')) {
                $table->timestamp('updated_at')->nullable();
            }
        });

        Schema::table('reviews', function (Blueprint $table) {
            if (! Schema::hasColumn('reviews', 'reviewer_id')) {
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reviews', 'reviewee_id')) {
                $table->foreignId('reviewee_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reviews', 'removed_at')) {
                $table->timestamp('removed_at')->nullable();
            }
            if (! Schema::hasColumn('reviews', 'removed_reason')) {
                $table->string('removed_reason', 500)->nullable();
            }
        });

        if (! Schema::hasIndex('reviews', 'reviews_deal_id_reviewer_id_unique')) {
            Schema::table('reviews', function (Blueprint $table) {
                $table->unique(['deal_id', 'reviewer_id']);
            });
        }

        Schema::table('campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('campaigns', 'video_types')) {
                $table->json('video_types')->nullable();
            }
            if (! Schema::hasColumn('campaigns', 'addons')) {
                $table->json('addons')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_deal_id_reviewer_id_unique');
        });
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['video_types', 'addons']);
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['reviewer_id']);
            $table->dropForeign(['reviewee_id']);
            $table->dropColumn(['reviewer_id', 'reviewee_id', 'removed_at', 'removed_reason']);
        });
        Schema::table('wallet_ledger', function (Blueprint $table) {
            $table->dropColumn(['balance_minor', 'reference', 'updated_at']);
        });
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropForeign(['deal_milestone_id']);
            $table->dropColumn(['deal_milestone_id', 'released_at', 'paid_out_at']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['deal_id']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['deal_id', 'user_id', 'reference', 'fee_minor']);
        });
        Schema::table('escrow_holds', function (Blueprint $table) {
            $table->dropColumn(['release_at']);
        });
        Schema::table('reports', function (Blueprint $table) {
            $table->dropForeign(['deal_id']);
            $table->dropForeign(['message_id']);
            $table->dropForeign(['reporter_id']);
            $table->dropColumn(['deal_id', 'message_id', 'reporter_id']);
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'is_flagged']);
        });
        Schema::table('deal_deliverables', function (Blueprint $table) {
            $table->dropColumn(['type', 'quantity', 'caption', 'status', 'file_path', 'final_url', 'submitted_at', 'approved_at']);
        });
        Schema::table('deal_milestones', function (Blueprint $table) {
            $table->dropColumn(['title', 'sort_order']);
        });
        Schema::table('deal_addons', function (Blueprint $table) {
            // up() created code with ->index(); drop the index first or
            // SQLite's table rebuild fails on the dangling index.
            $table->dropIndex(['code']);
            $table->dropColumn(['code']);
        });
    }
};
