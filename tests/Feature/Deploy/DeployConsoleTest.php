<?php

namespace Tests\Feature\Deploy;

use App\Models\AuditLog;
use App\Support\Deploy\DeployAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DeployConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-deploy-key-0123456789abcdefghijklmnop';

    protected function setUp(): void
    {
        parent::setUp();

        // The console keeps lockouts and results in the FILE cache (it must work before the
        // database exists). Point it at a private folder so tests never touch the dev cache.
        $path = storage_path('framework/testing/deploy-cache');
        File::ensureDirectoryExists($path);
        config(['cache.stores.file.path' => $path, 'crm.deploy.key' => self::KEY]);
        Cache::store('file')->flush();
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();

        parent::tearDown();
    }

    public function test_the_console_does_not_exist_without_a_long_enough_key(): void
    {
        config(['crm.deploy.key' => null]);
        $this->get('/deploy')->assertNotFound();
        $this->post('/deploy/unlock', ['key' => ''])->assertNotFound();

        config(['crm.deploy.key' => 'short-key']);
        $this->get('/deploy')->assertNotFound();
        $this->post('/deploy/unlock', ['key' => 'short-key'])->assertNotFound();
        $this->post('/deploy/run/migrate')->assertNotFound();
    }

    public function test_without_unlocking_only_the_key_form_is_shown(): void
    {
        $this->get('/deploy')
            ->assertOk()
            ->assertSee('Unlock the deployment console')
            ->assertDontSee('Run full deployment')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_a_wrong_key_is_rejected_and_repeated_failures_lock_the_ip_out(): void
    {
        $this->post('/deploy/unlock', ['key' => 'wrong'])
            ->assertRedirect(route('deploy.show', ['error' => 1]))
            ->assertCookieMissing(DeployAccess::COOKIE);

        foreach (range(2, 5) as $ignored) {
            $this->post('/deploy/unlock', ['key' => 'wrong']);
        }

        // Locked out: even the right key is refused now.
        $this->post('/deploy/unlock', ['key' => self::KEY])->assertCookieMissing(DeployAccess::COOKIE);
        $this->get('/deploy')->assertSee('Too many wrong keys');

        $this->assertTrue(AuditLog::query()->withoutGlobalScopes()->where('action', 'deploy.unlock_failed')->exists());
    }

    public function test_the_right_key_unlocks_the_console(): void
    {
        $cookie = $this->unlock();

        $this->withCookie(DeployAccess::COOKIE, $cookie)->get('/deploy')
            ->assertOk()
            ->assertSee('Run full deployment')
            ->assertSee('Health checks')
            ->assertSee('artisan schedule:run')
            ->assertDontSee(self::KEY);

        $this->assertTrue(AuditLog::query()->withoutGlobalScopes()->where('action', 'deploy.unlocked')->exists());
    }

    public function test_the_unlock_cookie_is_strict_http_only_and_scoped_to_the_console(): void
    {
        $cookie = $this->post('/deploy/unlock', ['key' => self::KEY])->getCookie(DeployAccess::COOKIE, decrypt: false);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/deploy', $cookie->getPath());
    }

    public function test_changing_the_key_ends_existing_unlocks(): void
    {
        $cookie = $this->unlock();

        config(['crm.deploy.key' => 'a-completely-different-key-0123456789abcdef']);

        $this->withCookie(DeployAccess::COOKIE, $cookie)->get('/deploy')->assertSee('Unlock the deployment console');
    }

    public function test_an_expired_unlock_is_not_accepted(): void
    {
        $cookie = $this->unlock();

        $this->travel((int) config('crm.deploy.unlock_minutes') + 1)->minutes();

        $this->withCookie(DeployAccess::COOKIE, $cookie)->get('/deploy')->assertSee('Unlock the deployment console');
    }

    public function test_actions_need_the_unlock_cookie_and_its_form_token(): void
    {
        $this->post('/deploy/run/migrate-status')->assertForbidden();

        $cookie = $this->unlock();

        // Cookie alone (e.g. a cross-site form post) is not enough.
        $this->withCookie(DeployAccess::COOKIE, $cookie)->post('/deploy/run/migrate-status')->assertForbidden();
        $this->withCookie(DeployAccess::COOKIE, $cookie)->post('/deploy/run/migrate-status', ['_deploy_token' => 'guess'])->assertForbidden();
    }

    public function test_only_whitelisted_actions_run(): void
    {
        $cookie = $this->unlock();
        $token = $this->tokenFrom($cookie);

        foreach (['migrate-fresh', 'db-wipe', 'migrate-rollback', 'tinker'] as $action) {
            $this->withCookie(DeployAccess::COOKIE, $cookie)
                ->post("/deploy/run/{$action}", ['_deploy_token' => $token])
                ->assertNotFound();
        }

        $this->withCookie(DeployAccess::COOKIE, $cookie)
            ->post('/deploy/run/migrate%3Afresh', ['_deploy_token' => $token])
            ->assertNotFound();
    }

    public function test_an_action_runs_and_its_output_is_shown_once(): void
    {
        $cookie = $this->unlock();

        $this->withCookie(DeployAccess::COOKIE, $cookie)
            ->post('/deploy/run/migrate-status', ['_deploy_token' => $this->tokenFrom($cookie)])
            ->assertRedirect(route('deploy.show'));

        $this->withCookie(DeployAccess::COOKIE, $cookie)->get('/deploy')
            ->assertSee('Show migration status')
            ->assertSee('Finished without errors')
            ->assertSee('php artisan migrate:status');

        // Shown once: a reload does not repeat the old result.
        $this->withCookie(DeployAccess::COOKIE, $cookie)->get('/deploy')->assertDontSee('Finished without errors');

        $entry = AuditLog::query()->withoutGlobalScopes()->where('action', 'deploy.ran')->sole();
        $this->assertNull($entry->organization_id);
        $this->assertSame('migrate-status', $entry->new_values['action']);
        $this->assertTrue($entry->new_values['ok']);
    }

    public function test_the_console_stays_reachable_in_maintenance_mode(): void
    {
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->app->maintenanceMode()->activate(['retry' => 60, 'status' => 503]);

        try {
            $this->get('/login')->assertStatus(503);
            $this->get('/deploy')->assertOk()->assertSee('Unlock the deployment console');
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }

    private function unlock(): string
    {
        $response = $this->post('/deploy/unlock', ['key' => self::KEY]);
        $response->assertRedirect(route('deploy.show'));

        return $this->cookieValue($response);
    }

    private function cookieValue(TestResponse $response): string
    {
        $cookie = $response->getCookie(DeployAccess::COOKIE);
        $this->assertNotNull($cookie, 'No unlock cookie was set.');

        return (string) $cookie->getValue();
    }

    private function tokenFrom(string $cookie): string
    {
        return (string) json_decode($cookie, true)['token'];
    }
}
