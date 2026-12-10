<?php

namespace Tests\Feature\Auth;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions\PlatformAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AreaAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.security.platform_requires_two_factor' => false]);

        // Test-only routes exercising the organization-area middleware stack.
        Route::middleware(['web', 'auth', 'organization', 'permission:leads.view.all'])
            ->get('/_test/organization-leads', fn () => 'ok');
    }

    public function test_platform_users_are_sent_from_the_dashboard_to_the_platform_area(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('platform.dashboard'));
    }

    public function test_the_platform_area_shows_aggregate_counts_only(): void
    {
        $organization = Organization::factory()->create(['name' => 'Acme Matrimony']);
        $this->asTenant($organization, fn () => Lead::factory()->count(3)->create());
        User::factory()->forOrganization($organization)->count(2)->create();

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('platform/dashboard')
                ->where('totals.organizations', 1)
                ->where('totals.leads', 3)
                ->where('organizations.data.0.name', 'Acme Matrimony')
                ->where('organizations.data.0.leads', 3)
                ->where('organizations.data.0.active_users', 2)
                ->where('auth.kind', 'platform')
                ->where('auth.permissions', [])
                ->where('auth.platformAbilities', PlatformAbility::all())
                ->where('organization', null));
    }

    public function test_organization_users_cannot_open_the_platform_area(): void
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();

        $this->actingAs($admin)->get(route('platform.dashboard'))->assertForbidden();
    }

    public function test_platform_users_must_turn_on_two_factor_when_required(): void
    {
        config(['crm.security.platform_requires_two_factor' => true]);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get(route('platform.dashboard'))
            ->assertRedirect(route('security.edit'))
            ->assertSessionHas('error');

        $this->actingAs(User::factory()->platformAdmin()->withTwoFactor()->create())
            ->get(route('platform.dashboard'))
            ->assertOk();
    }

    public function test_platform_users_cannot_open_organization_routes(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get('/_test/organization-leads')
            ->assertForbidden();
    }

    public function test_organization_routes_require_the_permission(): void
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
        $telecaller = User::factory()->forOrganization($admin->organization)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($admin)->get('/_test/organization-leads')->assertOk();
        $this->actingAs($telecaller)->get('/_test/organization-leads')->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('platform.dashboard'))->assertRedirect(route('login'));
        $this->get('/_test/organization-leads')->assertRedirect(route('login'));
    }

    public function test_organization_users_receive_their_roles_and_permissions(): void
    {
        $telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($telecaller)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('auth.kind', 'organization')
                ->where('auth.roles', ['Telecaller'])
                ->where('auth.permissions', ['corrections.request', 'leads.work', 'reports.own'])
                ->where('auth.platformAbilities', [])
                ->where('organization.id', $telecaller->organization_id)
                ->where('leadSummary.scope', 'own')
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->missing('auth.user.two_factor_secret'));
    }
}
