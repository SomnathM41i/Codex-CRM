<?php

namespace Tests\Feature\Organization;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganizationSettingsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_client_admin_edits_their_own_organization_only(): void
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
        $other = Organization::factory()->create(['name' => 'Other']);

        $this->actingAs($admin)->put(route('organization.settings.update'), [
            'id' => $other->id, // ignored
            'name' => 'Our Company',
            'timezone' => 'Asia/Dubai',
            'default_country' => 'AE',
            'settings' => ['default_assignment_days' => 2, 'expiry_warning_hours' => 6, 'followup_reminder_minutes' => 10],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Our Company', $admin->organization->refresh()->name);
        $this->assertSame(2, $admin->organization->setting('default_assignment_days'));
        $this->assertSame('Other', $other->refresh()->name);
    }

    public function test_only_settings_managers_reach_the_settings(): void
    {
        $manager = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($manager)->get(route('organization.settings.edit'))->assertForbidden();
    }

    public function test_the_audit_log_shows_only_this_organizations_entries(): void
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
        $other = Organization::factory()->create();

        $this->asTenant($admin->organization, fn () => app(AuditLogger::class)->record('test.ours'));
        $this->asTenant($other, fn () => app(AuditLogger::class)->record('test.theirs'));

        $this->actingAs($admin)->get(route('audit-log.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organization/audit-log')
                ->where('logs.total', 1)
                ->where('logs.data.0.action', 'test.ours'));

        $this->assertSame(2, AuditLog::query()->count()); // no tenant: platform sees all
    }

    public function test_the_audit_log_needs_its_permission(): void
    {
        $manager = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($manager)->get(route('audit-log.index'))->assertForbidden();
    }
}
