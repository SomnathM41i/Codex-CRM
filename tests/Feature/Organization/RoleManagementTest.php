<?php

namespace Tests\Feature\Organization;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->create();
    }

    public function test_a_custom_role_is_created_in_the_organization(): void
    {
        $this->actingAs($this->admin)->post(route('roles.store'), [
            'name' => 'Senior Telecaller',
            'description' => 'Works leads and sees reports',
            'permissions' => ['leads.work', 'reports.own', 'corrections.request'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::query()->forOrganization($this->org)->where('name', 'Senior Telecaller')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertEqualsCanonicalizing(['leads.work', 'reports.own', 'corrections.request'], $role->permissions->pluck('name')->all());
        $this->assertSame('role.created', AuditLog::query()->latest('id')->value('action'));
    }

    public function test_unknown_permissions_and_duplicate_names_are_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('roles.store'), [
            'name' => 'Telecaller',
            'permissions' => ['platform.organizations.manage'],
        ])->assertSessionHasErrors(['name', 'permissions.0']);
    }

    public function test_the_client_admin_role_is_locked(): void
    {
        $clientAdmin = Role::systemRole($this->org, Role::CLIENT_ADMIN);

        $this->actingAs($this->admin)->put(route('roles.update', $clientAdmin), [
            'name' => 'Client Admin', 'permissions' => ['users.view'],
        ])->assertSessionHasErrors('permissions');

        $this->assertGreaterThan(1, $clientAdmin->fresh()->permissions->count());
    }

    public function test_other_built_in_roles_can_be_edited_but_not_renamed_or_deleted(): void
    {
        $telecaller = Role::systemRole($this->org, Role::TELECALLER);

        $this->actingAs($this->admin)->put(route('roles.update', $telecaller), [
            'name' => 'Caller', 'permissions' => ['leads.work'],
        ])->assertSessionHasNoErrors();

        $telecaller->refresh();
        $this->assertSame('Telecaller', $telecaller->name);
        $this->assertSame(['leads.work'], $telecaller->permissions->pluck('name')->all());

        $this->actingAs($this->admin)->delete(route('roles.destroy', $telecaller))->assertSessionHasErrors('role');
    }

    public function test_a_custom_role_can_be_deleted_only_when_nobody_has_it(): void
    {
        $role = $this->asTenant($this->org, fn () => Role::query()->create(['name' => 'Temp', 'guard_name' => 'web', 'organization_id' => $this->org->id]));
        $holder = User::factory()->forOrganization($this->org)->create();
        $this->asTenant($this->org, fn () => $holder->assignRole($role));

        $this->actingAs($this->admin)->delete(route('roles.destroy', $role))->assertSessionHasErrors('role');

        $this->asTenant($this->org, fn () => $holder->removeRole($role));
        $this->actingAs($this->admin)->delete(route('roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertNull(Role::query()->find($role->id));
    }

    public function test_another_organizations_role_is_not_found(): void
    {
        $foreign = Role::systemRole(Organization::factory()->create(), Role::TELECALLER);

        $this->actingAs($this->admin)->get(route('roles.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->put(route('roles.update', $foreign), ['name' => 'X', 'permissions' => []])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('roles.destroy', $foreign))->assertNotFound();
    }

    public function test_role_managers_cannot_grant_permissions_they_lack(): void
    {
        $roleAdmin = $this->asTenant($this->org, function () {
            $role = Role::query()->create(['name' => 'Role admin', 'guard_name' => 'web', 'organization_id' => $this->org->id]);
            $role->syncPermissions(['roles.manage', 'users.view']);

            return $role;
        });
        $user = User::factory()->forOrganization($this->org)->create();
        $this->asTenant($this->org, fn () => $user->assignRole($roleAdmin));

        $this->actingAs($user)->post(route('roles.store'), [
            'name' => 'Power', 'permissions' => ['users.view', 'leads.delete'],
        ])->assertSessionHasErrors('permissions');

        $this->actingAs($user)->post(route('roles.store'), [
            'name' => 'Viewer', 'permissions' => ['users.view'],
        ])->assertSessionHasNoErrors();
    }

    public function test_only_role_managers_reach_the_role_screens(): void
    {
        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($manager)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('roles.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('roles.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('roles.edit', Role::systemRole($this->org, Role::TELECALLER)))->assertOk();
    }
}
