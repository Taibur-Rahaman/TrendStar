<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Security fix M2: affiliate sales carry the order/payment reference they
 * were recorded against, so settlement can reconcile a sale with a real
 * order. Nullable: sales recorded before this migration have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_affiliate_sales', function (Blueprint $table) {
            $table->string('order_reference', 255)->nullable()->after('sale_amount_minor');
        });
    }

    public function down(): void
    {
        Schema::table('live_affiliate_sales', function (Blueprint $table) {
            $table->dropColumn('order_reference');
        });
    }
};
