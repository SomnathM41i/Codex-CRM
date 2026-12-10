<?php

namespace Tests\Feature\Permissions;

use App\Actions\Organizations\ProvisionOrganizationDefaults;
use App\Enums\LeadStage;
use App\Models\BusinessType;
use App\Models\CustomFieldDefinition;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions\PermissionCatalogue;
use App\Support\Permissions\PlatformAbility;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class OrganizationPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_organization_gets_its_defaults(): void
    {
        $type = BusinessType::factory()->create(['default_custom_fields' => [
            ['key' => 'age', 'label' => 'Age', 'type' => 'number'],
            ['key' => 'education', 'label' => 'Education', 'type' => 'text'],
        ]]);
        $org = Organization::factory()->create(['business_type_id' => $type->id]);

        $this->asTenant($org, function () use ($org) {
            $this->assertEqualsCanonicalizing(
                [Role::CLIENT_ADMIN, Role::SALES_MANAGER, Role::TELECALLER],
                Role::query()->forOrganization($org)->pluck('system_key')->all(),
            );
            $this->assertSame(['New', 'Contacted', 'Follow-up', 'Interested', 'Converted', 'Lost'],
                LeadStatus::query()->orderBy('sort_order')->pluck('name')->all());
            $this->assertSame('new', LeadStatus::query()->where('is_default', true)->value('slug'));
            $this->assertSame(LeadStage::Won, LeadStatus::query()->where('slug', 'converted')->first()->stage);
            $this->assertSame(LeadStage::Lost, LeadStatus::query()->where('slug', 'lost')->first()->stage);
            $this->assertTrue(LeadSource::query()->where('slug', LeadSource::CSV_IMPORT)->value('is_system'));
            $this->assertSame(['age', 'education'], CustomFieldDefinition::query()->orderBy('sort_order')->pluck('key')->all());
        });
    }

    public function test_provisioning_is_idempotent(): void
    {
        $org = Organization::factory()->create();
        app(ProvisionOrganizationDefaults::class)->handle($org);

        $this->assertSame(3, Role::query()->forOrganization($org)->count());
        $this->assertSame(6, $this->asTenant($org, fn () => LeadStatus::query()->count()));
    }

    public function test_default_roles_have_the_expected_permissions(): void
    {
        $org = Organization::factory()->create();

        $this->asTenant($org, function () {
            $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
            $manager = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create();

            $this->assertTrue($admin->can('leads.view.all'));
            $this->assertTrue($admin->can('imports.create'));
            $this->assertTrue($admin->can('roles.manage'));
            $this->assertFalse($admin->can('leads.work'));

            $this->assertTrue($manager->can('leads.view.team'));
            $this->assertTrue($manager->can('reviews.manage.team'));
            $this->assertFalse($manager->can('leads.view.all'));
            $this->assertFalse($manager->can('imports.create'));

            $this->assertTrue($telecaller->can('leads.work'));
            $this->assertFalse($telecaller->can('leads.view.team'));
            $this->assertFalse($telecaller->can('exports.team'));
            $this->assertFalse($telecaller->can('leads.update_identity'));
        });
    }

    public function test_permission_checks_are_correct_in_every_organization(): void
    {
        // Regression: a tenant scope on Role once poisoned Spatie's shared permission cache,
        // so only the first organization's roles were recognised.
        foreach (Organization::factory()->count(3)->create() as $org) {
            $this->asTenant($org, function () {
                $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
                $this->assertTrue($admin->can('leads.view.all'));
            });
        }
    }

    public function test_roles_cannot_cross_organizations(): void
    {
        [$orgA, $orgB] = Organization::factory()->count(2)->create();
        $userB = User::factory()->forOrganization($orgB)->create();

        $this->expectException(TenantMismatchException::class);

        $this->asTenant($orgB, fn () => $userB->assignRole(Role::systemRole($orgA, Role::CLIENT_ADMIN)));
    }

    public function test_custom_roles_are_scoped_to_their_organization(): void
    {
        [$orgA, $orgB] = Organization::factory()->count(2)->create();

        $this->asTenant($orgA, function () use ($orgA) {
            $teamLead = Role::query()->create(['name' => 'Team Lead', 'guard_name' => 'web', 'organization_id' => $orgA->id]);
            $teamLead->givePermissionTo('leads.view.team', 'communications.log');

            $user = User::factory()->create();
            $user->assignRole($teamLead);

            $this->assertTrue($user->can('leads.view.team'));
            $this->assertFalse($user->can('leads.view.all'));
        });

        // The same role name is free in another organization.
        $this->asTenant($orgB, fn () => Role::query()->create(['name' => 'Team Lead', 'guard_name' => 'web', 'organization_id' => $orgB->id]));
        $this->assertSame(1, Role::query()->forOrganization($orgB)->where('name', 'Team Lead')->count());
    }

    public function test_platform_abilities_are_gates_not_organization_permissions(): void
    {
        Organization::factory()->create();

        $this->assertSame(PermissionCatalogue::names(), Permission::query()->orderBy('id')->pluck('name')->all());
        foreach (PlatformAbility::all() as $ability) {
            $this->assertStringStartsWith('platform.', $ability);
            $this->assertFalse(Permission::query()->where('name', $ability)->exists());
        }
    }

    public function test_only_active_platform_users_hold_platform_abilities(): void
    {
        $org = Organization::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $inactivePlatformAdmin = User::factory()->platformAdmin()->inactive()->create();
        $clientAdmin = $this->asTenant($org, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());

        $this->assertTrue(Gate::forUser($platformAdmin)->allows(PlatformAbility::MANAGE_ORGANIZATIONS));
        $this->assertFalse(Gate::forUser($inactivePlatformAdmin)->allows(PlatformAbility::MANAGE_ORGANIZATIONS));
        $this->assertFalse($this->asTenant($org, fn () => Gate::forUser($clientAdmin)->allows(PlatformAbility::MANAGE_ORGANIZATIONS)));
    }
}
