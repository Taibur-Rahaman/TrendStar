<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lane K — deal payout-rail fields (MERGE REWRITE).
 *
 * `guarantee_applies` already exists on deals (Lane B 000433 / Brief 1
 * flow), so it is NOT added here — and down() deliberately does not drop
 * it. The other five columns are new and added guarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            if (! Schema::hasColumn('deals', 'payout_method')) {
                $table->string('payout_method', 20)->default('escrow'); // escrow | p2p | crypto | direct_bank
            }
            if (! Schema::hasColumn('deals', 'payout_channel')) {
                $table->string('payout_channel', 40)->nullable(); // wise | payoneer | crypto_p2p | bank_transfer | swift | escrow_hold
            }
            if (! Schema::hasColumn('deals', 'payout_details')) {
                $table->json('payout_details')->nullable(); // wallet address, account reference, network
            }
            if (! Schema::hasColumn('deals', 'payout_confirmed_at')) {
                $table->timestamp('payout_confirmed_at')->nullable();
            }
            if (! Schema::hasColumn('deals', 'payout_confirmed_by')) {
                $table->foreignId('payout_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropForeign(['payout_confirmed_by']);
            $table->dropColumn(['payout_method', 'payout_channel', 'payout_details', 'payout_confirmed_at', 'payout_confirmed_by']);
        });
    }
};
