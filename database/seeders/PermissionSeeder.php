<?php

namespace Database\Seeders;

use App\Support\Permissions\PermissionCatalogue;
use Illuminate\Database\Seeder;

/**
 * Syncs the organization permission catalogue. Idempotent — safe on every deploy.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $orphans = PermissionCatalogue::sync();

        if ($orphans !== []) {
            $this->command->warn('Permissions no longer in the catalogue (not deleted): '.implode(', ', $orphans));
        }
    }
}
