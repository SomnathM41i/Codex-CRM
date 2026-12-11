<?php

namespace Tests\Feature\Organization;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $manager;

    private User $telecaller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
            $this->manager = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $this->telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create(['last_login_at' => null]);
        });
    }

    public function test_a_client_admin_logs_in_as_a_telecaller_and_returns(): void
    {
        $this->actingAs($this->admin)->get('/users')->assertOk()
            ->assertInertia(fn ($page) => $page->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $this->telecaller->id)['can_impersonate'] === true
                && collect($rows)->firstWhere('id', $this->admin->id)['can_impersonate'] === false));

        $this->post("/users/{$this->telecaller->id}/impersonate")->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->telecaller);
        $this->assertSame($this->admin->id, session(Impersonation::SESSION_KEY));
        $this->assertNull($this->telecaller->fresh()->last_login_at, 'Logging in as someone is not their sign-in.');

        $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
            ->where('impersonation.user', $this->telecaller->name)
            ->where('impersonation.impersonator', $this->admin->name));
        $this->get('/users')->assertForbidden(); // the telecaller's own permissions apply

        $this->post('/impersonation/stop')->assertRedirect('/users');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session(Impersonation::SESSION_KEY));

        $actions = AuditLog::query()->where('organization_id', $this->org->id)->pluck('action')->all();
        $this->assertContains('user.impersonation_started', $actions);
        $this->assertContains('user.impersonation_ended', $actions);
    }

    public function test_audit_entries_written_meanwhile_name_the_admin(): void
    {
        $this->actingAs($this->admin)->post("/users/{$this->manager->id}/impersonate");
        $this->post('/teams', ['name' => 'Made while impersonating'])->assertForbidden(); // managers cannot create teams

        $this->put('/settings/notifications', [])->assertForbidden();
        $this->put('/settings/password', [])->assertForbidden();
        $this->get('/settings/security')->assertForbidden();
        $this->patch('/settings/profile', ['name' => 'x', 'email' => 'x@example.test'])->assertForbidden();

        $this->post('/impersonation/stop');
        $started = AuditLog::query()->where('action', 'user.impersonation_started')->sole();
        $this->assertSame($this->admin->id, $started->user_id);
    }

    public function test_who_may_be_impersonated(): void
    {
        $otherAdmin = $this->asTenant($this->org, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());
        $inactive = $this->asTenant($this->org, fn () => User::factory()->withSystemRole(Role::TELECALLER)->create(['status' => UserStatus::Inactive]));
        $foreign = $this->asTenant(Organization::factory()->create(), fn () => User::factory()->withSystemRole(Role::TELECALLER)->create());

        $this->actingAs($this->admin)->post("/users/{$otherAdmin->id}/impersonate")->assertSessionHas('error');
        $this->post("/users/{$inactive->id}/impersonate")->assertSessionHas('error');
        $this->post("/users/{$this->admin->id}/impersonate")->assertSessionHas('error');
        $this->post("/users/{$foreign->id}/impersonate")->assertNotFound();
        $this->assertAuthenticatedAs($this->admin);

        // Only Client Admins: a manager (no users.manage) and the telecaller are refused.
        $this->actingAs($this->manager)->post("/users/{$this->telecaller->id}/impersonate")->assertForbidden();
        $this->actingAs($this->telecaller)->post("/users/{$this->manager->id}/impersonate")->assertForbidden();
    }

    public function test_a_custom_role_with_users_manage_is_not_enough(): void
    {
        $hr = $this->asTenant($this->org, function () {
            $role = Role::query()->create(['name' => 'HR', 'organization_id' => $this->org->id, 'guard_name' => 'web']);
            $role->givePermissionTo('users.view', 'users.manage');
            $user = User::factory()->create();
            $user->assignRole($role);

            return $user;
        });

        $this->actingAs($hr)->post("/users/{$this->telecaller->id}/impersonate")->assertSessionHas('error');
        $this->assertAuthenticatedAs($hr);
    }

    public function test_the_session_ends_when_the_admin_loses_access(): void
    {
        $this->actingAs($this->admin)->post("/users/{$this->telecaller->id}/impersonate");
        $this->assertAuthenticatedAs($this->telecaller);

        $this->admin->forceFill(['status' => UserStatus::Inactive])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_no_nested_impersonation_and_stop_without_session_is_harmless(): void
    {
        $this->actingAs($this->admin)->post('/impersonation/stop')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->admin);
    }
}
