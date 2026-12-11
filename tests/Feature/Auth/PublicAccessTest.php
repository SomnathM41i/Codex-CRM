<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PublicAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_landing_page_and_the_crm_needs_a_login(): void
    {
        $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page->component('welcome'));
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_only_organization_registration_is_public(): void
    {
        // Fortify's single-user sign-up stays off: people join an organization only by
        // registering a whole organization (or being added by its admin).
        $this->assertFalse(Features::enabled(Features::registration()));
        $this->assertFalse(Route::has('register'));

        $this->post('/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors(['business_type_id', 'admin.email']);

        $this->assertFalse(User::query()->withoutGlobalScopes()->where('email', 'intruder@example.com')->exists());
    }
}
