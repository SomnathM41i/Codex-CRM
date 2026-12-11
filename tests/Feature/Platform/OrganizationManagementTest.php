<?php

namespace Tests\Feature\Platform;

use App\Enums\OrganizationStatus;
use App\Models\AuditLog;
use App\Models\BusinessType;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.security.platform_requires_two_factor' => false]);
        $this->platform = User::factory()->platformAdmin()->create();
    }

    public function test_platform_creates_an_organization_with_defaults_and_its_first_client_admin(): void
    {
        $type = BusinessType::factory()->create(['default_custom_fields' => [['key' => 'age', 'label' => 'Age', 'type' => 'number']]]);

        $this->actingAs($this->platform)
            ->post(route('platform.organizations.store'), $this->payload(['business_type_id' => $type->id]))
            ->assertRedirect(route('platform.dashboard'))
            ->assertSessionHasNoErrors();

        $organization = Organization::query()->where('code', 'ACME')->firstOrFail();
        $this->assertSame(OrganizationStatus::Active, $organization->status);
        $this->assertSame($this->platform->id, $organization->created_by);
        $this->assertSame(5, $organization->setting('default_assignment_days'));

        $admin = User::query()->where('email', 'owner@acme.test')->firstOrFail();
        $this->assertSame($organization->id, $admin->organization_id);
        $this->asTenant($organization, function () use ($admin) {
            $this->assertTrue($admin->hasRole(Role::systemRole($admin->organization_id, Role::CLIENT_ADMIN)));
            $this->assertSame(6, LeadStatus::query()->count());
        });

        $this->assertEqualsCanonicalizing(
            ['organization.created', 'user.created'],
            AuditLog::query()->where('organization_id', $organization->id)->pluck('action')->all(),
        );

        // The new admin can sign in straight away.
        auth()->logout();
        $this->post(route('login.store'), ['email' => 'owner@acme.test', 'password' => 'Secret-pass-123'])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_codes_and_admin_emails_must_be_unique(): void
    {
        $existing = Organization::factory()->create(['code' => 'ACME']);
        User::factory()->forOrganization($existing)->create(['email' => 'owner@acme.test']);

        $this->actingAs($this->platform)
            ->post(route('platform.organizations.store'), $this->payload(['code' => 'acme']))
            ->assertSessionHasErrors(['code', 'admin.email']);
    }

    public function test_organization_staff_cannot_manage_organizations(): void
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();

        $this->actingAs($admin)->get(route('platform.organizations.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('platform.organizations.store'), $this->payload())->assertForbidden();
        $this->actingAs($admin)->post(route('platform.organizations.suspend', $admin->organization_id), ['reason' => 'x x x'])->assertForbidden();
    }

    public function test_platform_updates_profile_and_settings_but_never_the_code(): void
    {
        $organization = Organization::factory()->create(['code' => 'KEEP']);

        $this->actingAs($this->platform)
            ->put(route('platform.organizations.update', $organization), [
                ...$this->payload(),
                'name' => 'Renamed Ltd',
                'code' => 'CHANGED',
                'settings' => ['default_assignment_days' => 7, 'expiry_warning_hours' => 12, 'followup_reminder_minutes' => 15],
            ])
            ->assertSessionHasNoErrors();

        $organization->refresh();
        $this->assertSame('Renamed Ltd', $organization->name);
        $this->assertSame('KEEP', $organization->code);
        $this->assertSame(7, $organization->setting('default_assignment_days'));
        $this->assertSame(1, AuditLog::query()->where('action', 'organization.updated')->count());
    }

    public function test_settings_are_validated(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->platform)
            ->put(route('platform.organizations.update', $organization), [
                ...$this->payload(),
                'timezone' => 'Mars/Olympus',
                'settings' => ['default_assignment_days' => 0, 'expiry_warning_hours' => 1, 'followup_reminder_minutes' => 1],
            ])
            ->assertSessionHasErrors(['timezone', 'settings.default_assignment_days']);
    }

    public function test_suspending_requires_a_reason_and_blocks_the_organization(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->forOrganization($organization)->create();

        $this->actingAs($this->platform)
            ->post(route('platform.organizations.suspend', $organization), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->platform)
            ->post(route('platform.organizations.suspend', $organization), ['reason' => 'Unpaid invoice'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrganizationStatus::Suspended, $organization->refresh()->status);
        $this->assertSame('Unpaid invoice', AuditLog::query()->where('action', 'organization.suspended')->value('new_values')['reason']);

        auth()->logout();
        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])->assertSessionHasErrors('email');

        // Suspending twice is refused; reactivating works.
        $this->actingAs($this->platform)
            ->post(route('platform.organizations.suspend', $organization), ['reason' => 'Again'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->platform)
            ->post(route('platform.organizations.reactivate', $organization), ['reason' => 'Paid'])
            ->assertSessionHasNoErrors();
        $this->assertSame(OrganizationStatus::Active, $organization->refresh()->status);
    }

    public function test_the_create_and_edit_screens_render(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->platform)->get(route('platform.organizations.create'))->assertOk();
        $this->actingAs($this->platform)->get(route('platform.organizations.edit', $organization))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Acme Matrimony',
            'code' => 'ACME',
            'business_type_id' => BusinessType::query()->value('id') ?? BusinessType::factory()->create()->id,
            'email' => 'hello@acme.test',
            'phone' => '+91 98765 43210',
            'address' => 'Pune',
            'timezone' => 'Asia/Kolkata',
            'default_country' => 'in',
            'settings' => ['default_assignment_days' => 5, 'expiry_warning_hours' => 24, 'followup_reminder_minutes' => 30],
            'admin' => [
                'name' => 'Owner',
                'email' => 'owner@acme.test',
                'phone' => null,
                'password' => 'Secret-pass-123',
                'password_confirmation' => 'Secret-pass-123',
            ],
            ...$overrides,
        ];
    }
}
