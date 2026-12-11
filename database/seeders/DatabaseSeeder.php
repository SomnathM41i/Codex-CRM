<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production-safe reference data first; demo data only in local development.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            BusinessTypeSeeder::class,
            PlatformAdminSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
