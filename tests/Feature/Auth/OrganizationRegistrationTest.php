<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\BusinessType;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OrganizationRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private BusinessType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->type = BusinessType::factory()->create(['name' => 'Matrimony', 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Shubh Vivah Pune',
            'business_type_id' => $this->type->id,
            'phone' => '',
            'address' => 'Pune',
            'default_country' => 'IN',
            'timezone' => 'Asia/Kolkata',
            'website' => '',
            'admin' => [
                'name' => 'Asha Patil',
                'email' => 'Asha@Example.test',
                'phone' => '+91 98200 00001',
                'password' => 'Str0ng-pass-word!',
                'password_confirmation' => 'Str0ng-pass-word!',
            ],
        ], $overrides);
    }

    public function test_the_landing_and_registration_pages_are_public(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('welcome')->where('canRegister', true));
        $this->get('/register')->assertOk()->assertInertia(fn ($page) => $page->component('auth/register-organization'));
    }

    public function test_signed_in_users_skip_the_landing_page(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->asTenant($org, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());

        $this->actingAs($admin)->get('/')->assertRedirect('/dashboard');
        $this->actingAs($admin)->get('/register')->assertRedirect();
    }

    public function test_an_organization_registers_itself_without_platform_approval(): void
    {
        Notification::fake();

        $this->post('/register', $this->payload())->assertRedirect(route('verification.notice'));

        $org = Organization::query()->where('name', 'Shubh Vivah Pune')->sole();
        $this->assertTrue($org->isActive());
        $this->assertNull($org->created_by);
        $this->assertSame('SHUBHVIVAHPU', $org->code);
        $this->assertSame('asha@example.test', $org->email);

        $admin = User::query()->withoutGlobalScopes()->where('email', 'asha@example.test')->sole();
        $this->assertSame($org->id, $admin->organization_id);
        $this->assertNull($admin->email_verified_at);
        $this->assertAuthenticatedAs($admin);
        $this->asTenant($org, fn () => $this->assertTrue($admin->fresh()->hasRole(Role::systemRole($org, Role::CLIENT_ADMIN))));
        Notification::assertSentTo($admin, VerifyEmail::class);

        $this->assertTrue(AuditLog::query()->where('organization_id', $org->id)->where('action', 'organization.created')
            ->get()->contains(fn (AuditLog $log) => ($log->new_values['self_registered'] ?? false) === true));
    }

    public function test_the_crm_opens_only_after_the_email_is_verified(): void
    {
        Notification::fake();
        $this->post('/register', $this->payload());
        $admin = User::query()->withoutGlobalScopes()->where('email', 'asha@example.test')->sole();

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get('/leads')->assertRedirect(route('verification.notice'));

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $admin->id, 'hash' => sha1($admin->email)]);
        $this->get($url)->assertRedirect();

        $this->get('/dashboard')->assertOk();
        $this->get('/users')->assertOk();
    }

    public function test_codes_stay_unique_and_emails_cannot_be_reused(): void
    {
        Notification::fake();
        $this->post('/register', $this->payload());
        auth()->logout();

        $this->post('/register', $this->payload(['admin' => ['email' => 'other@example.test']]))->assertRedirect(route('verification.notice'));
        $codes = Organization::query()->where('name', 'Shubh Vivah Pune')->pluck('code');
        $this->assertCount(2, $codes->unique());
        auth()->logout();

        $this->post('/register', $this->payload(['name' => 'Another']))->assertSessionHasErrors('admin.email');
    }

    public function test_bots_filling_the_honeypot_and_bad_input_are_refused(): void
    {
        $this->post('/register', $this->payload(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->post('/register', $this->payload(['admin' => ['password_confirmation' => 'different']]))->assertSessionHasErrors('admin.password');
        $this->post('/register', $this->payload(['admin' => ['phone' => '']]))->assertSessionHasErrors('admin.phone');
        $this->post('/register', $this->payload(['business_type_id' => 999]))->assertSessionHasErrors('business_type_id');

        $this->assertSame(0, Organization::query()->count());
    }

    public function test_registration_can_be_switched_off(): void
    {
        config(['crm.registration.enabled' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->payload())->assertNotFound();
        $this->get('/')->assertInertia(fn ($page) => $page->where('canRegister', false));
    }

    public function test_staff_created_by_an_admin_need_no_verification(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->asTenant($org, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());
        $role = Role::systemRole($org, Role::TELECALLER);

        $this->actingAs($admin)->post('/users', [
            'name' => 'New Caller', 'email' => 'caller@example.test', 'phone' => '',
            'password' => 'Str0ng-pass-word!', 'password_confirmation' => 'Str0ng-pass-word!', 'role_id' => $role->id,
        ])->assertRedirect();

        $this->assertNotNull(User::query()->withoutGlobalScopes()->where('email', 'caller@example.test')->value('email_verified_at'));
    }
}
