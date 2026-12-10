<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_a_user_without_lead_permissions_sees_an_empty_summary()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('leadSummary.scope', 'none')
                ->where('leadSummary.total', 0));
    }

    public function test_the_client_admin_summary_counts_the_organizations_leads()
    {
        $admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
        $this->asTenant($admin->organization, fn () => Lead::factory()->count(4)->create());

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('leadSummary.scope', 'organization')
                ->where('leadSummary.total', 4)
                ->where('leadSummary.byState.0.state', 'available')
                ->where('leadSummary.byState.0.total', 4));
    }
}
