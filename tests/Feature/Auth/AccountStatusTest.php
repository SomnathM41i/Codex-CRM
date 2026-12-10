<?php

namespace Tests\Feature\Auth;

use App\Enums\OrganizationStatus;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AccountStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_log_in_and_the_login_is_recorded(): void
    {
        $user = User::factory()->withSystemRole(Role::TELECALLER)->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertSame('127.0.0.1', $user->last_login_ip);
    }

    public function test_a_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Your account has been deactivated. Please contact your administrator.']);

        $this->assertGuest();
        $this->assertNull($user->refresh()->last_login_at);
    }

    public function test_a_wrong_password_for_a_deactivated_user_gives_the_generic_error(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_users_of_a_suspended_organization_cannot_log_in(): void
    {
        $user = User::factory()->forOrganization(Organization::factory()->suspended()->create())->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Your organization\'s access is currently suspended. Please contact support.']);

        $this->assertGuest();
    }

    public function test_the_two_factor_login_path_applies_the_same_rules(): void
    {
        $this->skipUnlessFortifyFeature(Features::twoFactorAuthentication());

        $user = User::factory()->withTwoFactor()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('login.id');

        $this->assertGuest();
    }

    public function test_platform_users_can_log_in(): void
    {
        $platformUser = User::factory()->platformAdmin()->create();

        $this->post(route('login.store'), ['email' => $platformUser->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($platformUser);
    }

    public function test_a_user_deactivated_during_a_session_is_signed_out_on_the_next_request(): void
    {
        $user = User::factory()->withSystemRole(Role::TELECALLER)->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['status' => UserStatus::Inactive, 'deactivated_at' => now()])->save();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_suspending_an_organization_signs_its_users_out_on_the_next_request(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->forOrganization($organization)->create();

        $organization->forceFill(['status' => OrganizationStatus::Suspended, 'suspended_at' => now()])->save();

        $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivating_a_user_deletes_their_stored_sessions_and_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $colleague = User::factory()->forOrganization($user->organization)->create();
        $this->storeSessionFor($user);
        $this->storeSessionFor($colleague);

        $user->forceFill(['status' => UserStatus::Inactive])->save();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $colleague->id)->count());
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('remember_token'));
        $this->assertNotNull(DB::table('users')->where('id', $colleague->id)->value('remember_token'));
    }

    public function test_suspending_an_organization_deletes_only_its_users_sessions(): void
    {
        config(['session.driver' => 'database']);
        $organization = Organization::factory()->create();
        $member = User::factory()->forOrganization($organization)->create();
        $outsider = User::factory()->create();
        $this->storeSessionFor($member);
        $this->storeSessionFor($outsider);

        $organization->forceFill(['status' => OrganizationStatus::Suspended])->save();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $outsider->id)->count());
    }

    public function test_other_profile_changes_do_not_end_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $this->storeSessionFor($user);

        $user->update(['name' => 'Renamed']);

        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    private function storeSessionFor(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => fake()->unique()->sha1(),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }
}
