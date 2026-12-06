<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MERGE migration: Lane B's BRIEF1-MODEL-ADDITIONS.md lists five
 * CampaignApplication columns (creator_profile_id, proposed_amount_minor,
 * currency, applied_at, decided_at) that no lane's migration ever created.
 * They are added here, guarded, so the documented model additions work.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('campaign_applications', 'creator_profile_id')) {
                $table->foreignId('creator_profile_id')->nullable()->constrained()->nullOnDelete()->after('user_id');
            }
            if (! Schema::hasColumn('campaign_applications', 'proposed_amount_minor')) {
                $table->unsignedBigInteger('proposed_amount_minor')->nullable()->after('quoted_rate_minor');
            }
            if (! Schema::hasColumn('campaign_applications', 'currency')) {
                $table->string('currency', 3)->nullable()->after('proposed_amount_minor');
            }
            if (! Schema::hasColumn('campaign_applications', 'applied_at')) {
                $table->timestamp('applied_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('campaign_applications', 'decided_at')) {
                $table->timestamp('decided_at')->nullable()->after('applied_at');
            }
        });
    }

    public function down(): void
    {
        // No-op by design: in the merged tree Lane B migration 000421
        // already owns all five columns (and the unique index); 000590's
        // up() adds nothing, so there is nothing of its own to drop here.
        // 000421's down() removes the columns when it rolls back.
        // (Earlier version dropped the columns here and broke rollback:
        // the FK + unique index belong to 000421, not to this migration.)
    }
};
