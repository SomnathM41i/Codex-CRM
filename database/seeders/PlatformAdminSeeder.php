<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the first Platform Super Admin from CRM_PLATFORM_ADMIN_* environment values.
 * There is no default password: if none is configured, nothing is created.
 */
class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('crm.platform_admin');

        if (blank($config['email']) || blank($config['password'])) {
            $this->command->warn('No platform admin created: set CRM_PLATFORM_ADMIN_EMAIL and CRM_PLATFORM_ADMIN_PASSWORD.');

            return;
        }

        if (User::query()->where('email', $config['email'])->exists()) {
            $this->command->info("Platform admin {$config['email']} already exists.");

            return;
        }

        $user = new User(['name' => $config['name'], 'email' => $config['email'], 'password' => $config['password']]);
        $user->platform_role = PlatformRole::SuperAdmin;
        $user->status = UserStatus::Active;
        $user->email_verified_at = now();
        $user->save();

        $this->command->info("Platform admin {$config['email']} created. Remove CRM_PLATFORM_ADMIN_PASSWORD from .env now.");
    }
}
