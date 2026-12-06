<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // brand owner
            $table->string('title');
            $table->text('brief')->nullable();
            $table->string('category', 40)->index();
            $table->json('deliverables')->nullable(); // ["1 Reel","3 Stories","Usage 1 month"]
            $table->unsignedBigInteger('budget_min_minor')->default(0);
            $table->unsignedBigInteger('budget_max_minor')->default(0);
            $table->string('currency', 3)->default('BDT');
            $table->date('deadline')->nullable();
            $table->string('status', 12)->default('open')->index(); // draft | open | closed
            $table->timestamps();
        });

        Schema::create('campaign_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // applying creator
            $table->unsignedBigInteger('quoted_rate_minor');
            $table->text('message')->nullable();
            $table->string('status', 12)->default('pending'); // pending | shortlisted | hired | rejected
            $table->timestamps();
            $table->unique(['campaign_id', 'user_id']);
        });

        /*
         * Escrow-lite deal record. Brief 1 only lays down the shape; the money
         * flow (gateway charge, hold release, payout) arrives in a later brief.
         */
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique(); // TS-20418
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_user_id')->constrained('users');
            $table->foreignId('creator_user_id')->constrained('users');
            $table->string('title');
            $table->unsignedBigInteger('amount_minor');        // what the brand pays (0% brand fee)
            $table->string('currency', 3)->default('BDT');
            $table->unsignedBigInteger('commission_minor')->default(0); // 30% of amount
            $table->unsignedBigInteger('cashback_minor')->default(0);   // 10% from 2nd deal of the month
            $table->unsignedBigInteger('creator_net_minor')->default(0);
            $table->string('status', 20)->default('awaiting_escrow')->index();
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('draft_submitted_at')->nullable();
            $table->timestamp('draft_review_due_at')->nullable();   // submitted + 72h
            $table->timestamp('auto_approve_at')->nullable();       // submitted + 48h if no flags
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('payout_release_at')->nullable();     // approved + 7 days
            $table->timestamp('paid_out_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
        Schema::dropIfExists('campaign_applications');
        Schema::dropIfExists('campaigns');
    }
};
