<?php

namespace Tests\Feature\Security;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_baseline_security_headers(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->asTenant($org, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());

        foreach ([$this->get('/login'), $this->actingAs($admin)->get('/dashboard')] as $response) {
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
                ->assertHeaderMissing('Strict-Transport-Security');

            $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        }
    }

    public function test_hsts_is_sent_only_over_https_when_enabled(): void
    {
        config(['crm.security.hsts' => true, 'crm.security.hsts_max_age' => 600]);

        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=600; includeSubDomains');
    }
}
