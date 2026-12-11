<?php

namespace Tests\Feature\Organization;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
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

    public function test_a_client_admin_adds_a_user_to_their_own_organization_only(): void
    {
        $other = Organization::factory()->create();
        $telecaller = Role::systemRole($this->org, Role::TELECALLER);

        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Asha',
            'email' => 'asha@example.test',
            'phone' => '98765 43210',
            'role_id' => $telecaller->id,
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
            'organization_id' => $other->id, // ignored: the organization never comes from input
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'asha@example.test')->firstOrFail();
        $this->assertSame($this->org->id, $user->organization_id);
        $this->asTenant($this->org, fn () => $this->assertSame(['Telecaller'], $user->getRoleNames()->all()));
        $this->assertSame('user.created', AuditLog::query()->latest('id')->value('action'));
    }

    public function test_another_organizations_role_cannot_be_given(): void
    {
        $foreignRole = Role::systemRole(Organization::factory()->create(), Role::CLIENT_ADMIN);

        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'X', 'email' => 'x@example.test', 'role_id' => $foreignRole->id,
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('role_id');
    }

    public function test_another_organizations_user_is_not_found(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($this->admin)->get(route('users.edit', $outsider))->assertNotFound();
        $this->actingAs($this->admin)->post(route('users.deactivate', $outsider), ['reason' => 'Nope'])->assertNotFound();
    }

    public function test_managers_can_list_users_but_not_change_them(): void
    {
        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($manager)->get(route('users.index'))->assertOk();
        $this->actingAs($manager)->get(route('users.create'))->assertForbidden();
        $this->actingAs($manager)->post(route('users.deactivate', $this->admin), ['reason' => 'Coup'])->assertForbidden();
    }

    public function test_telecallers_cannot_see_users(): void
    {
        $telecaller = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($telecaller)->get(route('users.index'))->assertForbidden();
    }

    public function test_deactivating_and_reactivating_a_user(): void
    {
        $user = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->post(route('users.deactivate', $user), ['reason' => 'Left the company'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(UserStatus::Inactive, $user->status);
        $this->assertSame($this->admin->id, $user->deactivated_by);

        $this->actingAs($this->admin)->post(route('users.reactivate', $user), ['reason' => 'Rejoined'])->assertSessionHasNoErrors();
        $this->assertSame(UserStatus::Active, $user->refresh()->status);
        $this->assertSame(['user.deactivated', 'user.reactivated'], AuditLog::query()->where('auditable_id', $user->id)->where('action', 'like', 'user.%activated')->orderBy('id')->pluck('action')->all());
    }

    public function test_nobody_can_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)->post(route('users.deactivate', $this->admin), ['reason' => 'Bye'])->assertSessionHasErrors('reason');
    }

    public function test_the_last_active_client_admin_cannot_be_removed(): void
    {
        $second = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->create();
        $telecallerRole = Role::systemRole($this->org, Role::TELECALLER);

        // Two admins: one may demote the other.
        $this->actingAs($this->admin)->put(route('users.update', $second), [
            'name' => $second->name, 'email' => $second->email, 'role_id' => $telecallerRole->id,
        ])->assertSessionHasNoErrors();

        // Now the only active admin cannot demote themselves.
        $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
            'name' => $this->admin->name, 'email' => $this->admin->email, 'role_id' => $telecallerRole->id,
        ])->assertSessionHasErrors('role_id');

        // An inactive admin does not count.
        $inactive = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->inactive()->create();
        $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
            'name' => $this->admin->name, 'email' => $this->admin->email, 'role_id' => $telecallerRole->id,
        ])->assertSessionHasErrors('role_id');

        // With another active admin, one admin can deactivate the other.
        $this->actingAs($this->admin)->post(route('users.reactivate', $inactive), ['reason' => 'Back'])->assertSessionHasNoErrors();
        $this->actingAs($inactive->refresh())->post(route('users.deactivate', $this->admin), ['reason' => 'Handover'])->assertSessionHasNoErrors();
        $this->assertSame(UserStatus::Inactive, $this->admin->refresh()->status);
    }

    public function test_users_cannot_hand_out_more_power_than_they_have(): void
    {
        $hrRole = $this->asTenant($this->org, function () {
            $role = Role::query()->create(['name' => 'HR', 'guard_name' => 'web', 'organization_id' => $this->org->id]);
            $role->syncPermissions(['users.view', 'users.manage', 'leads.work']);

            return $role;
        });
        $hr = User::factory()->forOrganization($this->org)->create();
        $this->asTenant($this->org, fn () => $hr->assignRole($hrRole));

        // Can give the Telecaller role (leads.work, corrections.request, reports.own)? No: lacks two of them.
        $this->actingAs($hr)->post(route('users.store'), [
            'name' => 'New', 'email' => 'new@example.test', 'role_id' => Role::systemRole($this->org, Role::CLIENT_ADMIN)->id,
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('role_id');

        // Cannot change or deactivate the Client Admin.
        $this->actingAs($hr)->put(route('users.update', $this->admin), [
            'name' => 'Hacked', 'email' => $this->admin->email, 'role_id' => $hrRole->id,
        ])->assertSessionHasErrors('user');
        $this->actingAs($hr)->post(route('users.deactivate', $this->admin), ['reason' => 'Coup'])->assertSessionHasErrors('reason');
        $this->assertSame(UserStatus::Active, $this->admin->refresh()->status);

        // Can give its own role.
        $this->actingAs($hr)->post(route('users.store'), [
            'name' => 'Peer', 'email' => 'peer@example.test', 'role_id' => $hrRole->id,
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasNoErrors();
    }

    public function test_an_admin_sets_a_new_password_without_it_being_logged(): void
    {
        $user = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->put(route('users.password', $user), [
            'password' => 'Another-pass-456', 'password_confirmation' => 'Another-pass-456',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Another-pass-456', $user->refresh()->password));
        $log = AuditLog::query()->where('action', 'user.password_set')->firstOrFail();
        $this->assertNull($log->new_values);
        $this->actingAs($this->admin)->put(route('users.password', $this->admin), [
            'password' => 'Another-pass-456', 'password_confirmation' => 'Another-pass-456',
        ])->assertSessionHasErrors('password');
    }

    public function test_the_user_screens_render(): void
    {
        $user = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->get(route('users.index', ['search' => 'a', 'status' => 'active']))->assertOk();
        $this->actingAs($this->admin)->get(route('users.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('users.edit', $user))->assertOk();
    }
}
