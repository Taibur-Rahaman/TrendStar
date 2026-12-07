<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MERGE REWRITE (Lane G, 2026-12-06): Lane B already CREATEs referral_codes,
 * referral_code_uses, referral_partner_history, source_attributions,
 * referral_claims, referral_payouts and enrollment_bonuses, so this migration
 * only ADDs the Lane G columns those definitions lack (guarded by hasColumn).
 *
 * ONE LEDGER TABLE (merge decision): Lane G created a second ledger table
 * `referral_ledgers` (plural) while Lane B/D use `referral_ledger` (singular).
 * The unified table is Lane B's `referral_ledger` (first in merge order);
 * Lane G's columns are added here and the merged ReferralLedger model points
 * at it with a saving() bridge mirroring G names <-> B names. Lane D's admin
 * service and Lane G's domain service now read/write the same rows.
 * Status vocabulary is UNIFIED (Batch 2, referral cleanup): every writer
 * stores 'pending' for an unpaid row and 'paid' once marked paid. The old
 * Lane G 'finalised' status is gone; `finalised_at` remains as the timestamp
 * of when the row was locked in at deal completion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referral_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_codes', 'status')) {
                $table->string('status', 12)->default('active');
            }
        });

        Schema::table('referral_code_uses', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_code_uses', 'role')) {
                $table->string('role', 12)->nullable();
            }
        });

        Schema::table('referral_partner_history', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_partner_history', 'previous_partner_user_id')) {
                $table->foreignId('previous_partner_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('referral_partner_history', 'reason')) {
                $table->text('reason')->nullable();
            }
            if (! Schema::hasColumn('referral_partner_history', 'effective_from')) {
                $table->timestamp('effective_from')->nullable();
            }
        });

        Schema::table('source_attributions', function (Blueprint $table) {
            if (! Schema::hasColumn('source_attributions', 'pair_key')) {
                $table->string('pair_key')->nullable();
            }
            if (! Schema::hasColumn('source_attributions', 'friend_name')) {
                $table->string('friend_name')->nullable();
            }
            if (! Schema::hasColumn('source_attributions', 'friend_phone_hash')) {
                $table->string('friend_phone_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('source_attributions', 'notes')) {
                $table->text('notes')->nullable();
            }
        });

        if (! Schema::hasIndex('source_attributions', 'source_attributions_user_id_context_pair_key_unique')) {
            Schema::table('source_attributions', function (Blueprint $table) {
                $table->unique(['user_id', 'context', 'pair_key']);
            });
        }

        Schema::table('referral_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_claims', 'claimant_name')) {
                $table->string('claimant_name')->nullable();
            }
            if (! Schema::hasColumn('referral_claims', 'claimant_phone_hash')) {
                $table->string('claimant_phone_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('referral_claims', 'claimant_identity_hash')) {
                $table->string('claimant_identity_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('referral_claims', 'score')) {
                $table->unsignedTinyInteger('score')->nullable();
            }
        });

        if (! Schema::hasIndex('referral_claims', 'referral_claims_brand_profile_id_claimant_identity_hash_unique')) {
            Schema::table('referral_claims', function (Blueprint $table) {
                $table->unique(['brand_profile_id', 'claimant_identity_hash']);
            });
        }

        // Lane G's ledger columns onto Lane B's singular referral_ledger table.
        Schema::table('referral_ledger', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_ledger', 'deal_number')) {
                $table->unsignedInteger('deal_number')->nullable();
            }
            if (! Schema::hasColumn('referral_ledger', 'amount_minor')) {
                $table->unsignedBigInteger('amount_minor')->nullable();
            }
            if (! Schema::hasColumn('referral_ledger', 'first_referrer_user_id')) {
                $table->foreignId('first_referrer_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('referral_ledger', 'position_holder_user_id')) {
                $table->foreignId('position_holder_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('referral_ledger', 'first_bps')) {
                $table->unsignedInteger('first_bps')->nullable();
            }
            if (! Schema::hasColumn('referral_ledger', 'position_bps')) {
                $table->unsignedInteger('position_bps')->nullable();
            }
            if (! Schema::hasColumn('referral_ledger', 'first_minor')) {
                $table->unsignedBigInteger('first_minor')->default(0);
            }
            if (! Schema::hasColumn('referral_ledger', 'position_minor')) {
                $table->unsignedBigInteger('position_minor')->default(0);
            }
            if (! Schema::hasColumn('referral_ledger', 'total_minor')) {
                $table->unsignedBigInteger('total_minor')->default(0);
            }
            if (! Schema::hasColumn('referral_ledger', 'platform_retained_minor')) {
                $table->unsignedBigInteger('platform_retained_minor')->default(0);
            }
            if (! Schema::hasColumn('referral_ledger', 'finalised_at')) {
                $table->timestamp('finalised_at')->nullable();
            }
        });

        Schema::table('referral_payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('referral_payouts', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('referral_payouts', 'period_month')) {
                $table->string('period_month', 7)->nullable();
            }
            if (! Schema::hasColumn('referral_payouts', 'payout_channel')) {
                $table->string('payout_channel', 12)->nullable();
            }
            if (! Schema::hasColumn('referral_payouts', 'external_reference')) {
                $table->string('external_reference')->nullable();
            }
        });

        if (! Schema::hasIndex('referral_payouts', 'referral_payouts_user_id_period_month_unique')) {
            Schema::table('referral_payouts', function (Blueprint $table) {
                $table->unique(['user_id', 'period_month']);
            });
        }

        Schema::table('enrollment_bonuses', function (Blueprint $table) {
            if (! Schema::hasColumn('enrollment_bonuses', 'referrer_user_id')) {
                $table->foreignId('referrer_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('enrollment_bonuses', 'triggered_deal_id')) {
                $table->foreignId('triggered_deal_id')->nullable()->constrained('deals')->nullOnDelete();
            }
        });

        if (! Schema::hasIndex('enrollment_bonuses', 'enrollment_bonuses_brand_profile_id_unique')) {
            Schema::table('enrollment_bonuses', function (Blueprint $table) {
                $table->unique(['brand_profile_id']);
            });
        }
    }

    public function down(): void
    {
        // MariaDB error 1553 fix (L17): a unique index that backs a foreign
        // key cannot be dropped while the FK exists. The uniques on
        // enrollment_bonuses.brand_profile_id, referral_claims.brand_profile_id
        // and source_attributions.user_id each back a PRE-EXISTING FK from
        // the table's CREATE migration (000459 / 000455 / 000454), so the FK
        // is dropped first and re-added verbatim afterwards — down() removes
        // only what up() added, and a partial rollback leaves the tables
        // exactly as their CREATE migrations built them. The
        // referral_payouts unique backs an FK this migration itself created,
        // so there the FK is simply dropped BEFORE the unique (no re-add).
        Schema::table('enrollment_bonuses', function (Blueprint $table) {
            $table->dropForeign(['brand_profile_id']);
            $table->dropUnique('enrollment_bonuses_brand_profile_id_unique');
            $table->dropForeign(['referrer_user_id']);
            $table->dropForeign(['triggered_deal_id']);
            $table->dropColumn(['referrer_user_id', 'triggered_deal_id']);
        });
        Schema::table('enrollment_bonuses', function (Blueprint $table) {
            $table->foreign('brand_profile_id')->references('id')->on('brand_profiles')->restrictOnDelete();
        });
        Schema::table('referral_payouts', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique('referral_payouts_user_id_period_month_unique');
            $table->dropColumn(['user_id', 'period_month', 'payout_channel', 'external_reference']);
        });
        Schema::table('referral_ledger', function (Blueprint $table) {
            $table->dropForeign(['first_referrer_user_id']);
            $table->dropForeign(['position_holder_user_id']);
            $table->dropColumn(['deal_number', 'amount_minor', 'first_referrer_user_id', 'position_holder_user_id', 'first_bps', 'position_bps', 'first_minor', 'position_minor', 'total_minor', 'platform_retained_minor', 'finalised_at']);
        });
        Schema::table('referral_claims', function (Blueprint $table) {
            $table->dropForeign(['brand_profile_id']);
            $table->dropUnique('referral_claims_brand_profile_id_claimant_identity_hash_unique');
            $table->dropColumn(['claimant_name', 'claimant_phone_hash', 'claimant_identity_hash', 'score']);
        });
        Schema::table('referral_claims', function (Blueprint $table) {
            $table->foreign('brand_profile_id')->references('id')->on('brand_profiles')->cascadeOnDelete();
        });
        Schema::table('source_attributions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique('source_attributions_user_id_context_pair_key_unique');
            $table->dropColumn(['pair_key', 'friend_name', 'friend_phone_hash', 'notes']);
        });
        Schema::table('source_attributions', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('referral_partner_history', function (Blueprint $table) {
            $table->dropForeign(['previous_partner_user_id']);
            $table->dropColumn(['previous_partner_user_id', 'reason', 'effective_from']);
        });
        Schema::table('referral_code_uses', function (Blueprint $table) {
            $table->dropColumn(['role']);
        });
        Schema::table('referral_codes', function (Blueprint $table) {
            $table->dropColumn(['status']);
        });
    }
};
