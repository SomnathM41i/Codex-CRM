<?php

namespace Database\Seeders;

use App\Actions\Organizations\ProvisionOrganizationDefaults;
use App\Enums\OrganizationStatus;
use App\Enums\PlatformRole;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Models\BusinessType;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT DATA ONLY — refuses to run in any other environment.
 * Two fictional organizations with admins, sales teams, managers, telecallers and leads.
 * Every demo account uses the password "password".
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'password';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder only runs in the local or testing environment.');
        }

        $this->platformAdmin();

        $this->organization('Demo Matrimony', 'DEMOMAT', 'matrimony', 'demo-matrimony.test', 300);
        $this->organization('Demo Shop', 'DEMOSHOP', 'e-commerce', 'demo-shop.test', 200);

        $this->command->info('Demo data ready. Accounts use password "password", e.g. admin@demo-matrimony.test, platform@codex.test');
    }

    private function platformAdmin(): void
    {
        if (User::query()->where('email', 'platform@codex.test')->exists()) {
            return;
        }

        $user = new User(['name' => 'Codex Platform', 'email' => 'platform@codex.test', 'password' => self::PASSWORD]);
        $user->platform_role = PlatformRole::SuperAdmin;
        $user->status = UserStatus::Active;
        $user->email_verified_at = now();
        $user->save();
    }

    private function organization(string $name, string $code, string $businessType, string $domain, int $leadCount): void
    {
        if (Organization::query()->where('code', $code)->exists()) {
            return;
        }

        $organization = new Organization([
            'name' => $name,
            'email' => "contact@{$domain}",
            'timezone' => 'Asia/Kolkata',
            'default_country' => 'IN',
        ]);
        $organization->business_type_id = (int) BusinessType::query()->where('slug', $businessType)->value('id');
        $organization->code = $code;
        $organization->status = OrganizationStatus::Active;
        $organization->save();

        app(ProvisionOrganizationDefaults::class)->handle($organization);

        app(TenantContext::class)->runAs($organization, function () use ($organization, $domain, $leadCount) {
            $this->user($organization, 'Client Admin', "admin@{$domain}", Role::CLIENT_ADMIN);

            foreach (['North', 'South'] as $index => $teamName) {
                $team = Team::query()->create(['name' => "{$teamName} Team"]);
                $manager = $this->user($organization, "{$teamName} Manager", Str::lower($teamName)."-manager@{$domain}", Role::SALES_MANAGER);
                $this->member($team, $manager, TeamMemberRole::Manager);

                foreach (range(1, 3) as $n) {
                    $telecaller = $this->user($organization, "{$teamName} Telecaller {$n}", Str::lower($teamName)."-tc{$n}@{$domain}", Role::TELECALLER);
                    $this->member($team, $telecaller, TeamMemberRole::Telecaller);
                }
            }

            Lead::factory()->count($leadCount)->create();
        });
    }

    private function user(Organization $organization, string $name, string $email, string $systemRole): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => self::PASSWORD]);
        $user->organization_id = $organization->getKey();
        $user->status = UserStatus::Active;
        $user->email_verified_at = now();
        $user->save();

        $user->assignRole(Role::systemRole($organization, $systemRole));

        return $user;
    }

    private function member(Team $team, User $user, TeamMemberRole $role): void
    {
        TeamMember::query()->create([
            'team_id' => $team->getKey(),
            'user_id' => $user->getKey(),
            'member_role' => $role,
            'joined_at' => now(),
        ]);
    }
}
