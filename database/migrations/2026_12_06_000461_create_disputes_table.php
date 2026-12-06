<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('raised_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 50); // not_delivered|late_delivery|video_deleted|fake_views|quality|wrong_payment|other
            $table->text('description');
            $table->string('status', 20)->default('open'); // open|under_review|resolved_refund|resolved_release|resolved_replacement|closed
            $table->text('resolution')->nullable();
            $table->bigInteger('refund_amount_minor')->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->foreignId('resolved_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disputes');
    }
};
