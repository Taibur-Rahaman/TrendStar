<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Locked platform settings first (every environment, incl. production).
        $this->call(TrendstarSettingsSeeder::class);

        // Demo marketplace content only outside production. No admin is seeded:
        // create one with `php artisan trendstar:make-admin`.
        if (! app()->isProduction()) {
            $this->call(DemoMarketplaceSeeder::class);
        }
    }
}
