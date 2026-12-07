<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brief 6: creator + brand profile flows and the settings page.
 *
 * Only columns that genuinely did not exist anywhere in the tree:
 *  - creator_profiles.social_handles   typed handles per platform (connected_social_accounts
 *                                      is reserved for OAuth and drives the "Connected" badge)
 *  - creator_profiles.followers_count  total followers / subscribers the creator reports
 *  - portfolio_items.thumbnail_path    uploaded thumbnail for a portfolio Reel (WebP)
 *  - brand_profiles.contact_* + billing_*  private contact and billing details
 *  - users.notification_preferences    in-app notification switches on the Settings page
 * Every add is hasColumn-guarded, like the Lane B ALTER migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('creator_profiles', 'social_handles')) {
                $table->json('social_handles')->nullable();
            }
            if (! Schema::hasColumn('creator_profiles', 'followers_count')) {
                $table->unsignedBigInteger('followers_count')->default(0);
            }
        });

        Schema::table('portfolio_items', function (Blueprint $table) {
            if (! Schema::hasColumn('portfolio_items', 'thumbnail_path')) {
                $table->string('thumbnail_path')->nullable();
            }
        });

        Schema::table('brand_profiles', function (Blueprint $table) {
            foreach ([
                'contact_name' => 120,
                'contact_email' => 190,
                'contact_phone' => 20,
                'billing_name' => 190,
                'billing_tax_id' => 60,
            ] as $column => $length) {
                if (! Schema::hasColumn('brand_profiles', $column)) {
                    $table->string($column, $length)->nullable();
                }
            }
            if (! Schema::hasColumn('brand_profiles', 'billing_address')) {
                $table->text('billing_address')->nullable();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable();
            }
        });
    }

    public function down(): void
    {
        $drops = [
            'creator_profiles' => ['social_handles', 'followers_count'],
            'portfolio_items' => ['thumbnail_path'],
            'brand_profiles' => ['contact_name', 'contact_email', 'contact_phone', 'billing_name', 'billing_tax_id', 'billing_address'],
            'users' => ['notification_preferences'],
        ];

        foreach ($drops as $tableName => $columns) {
            $present = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($tableName, $c)));
            if ($present !== []) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($present));
            }
        }
    }
};
