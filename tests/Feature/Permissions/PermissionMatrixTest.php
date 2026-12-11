<?php

namespace Tests\Feature\Permissions;

use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 11 hardening: the role × page matrix.
 *
 * Two independent checks, so a mistake in one is caught by the other:
 *  1. derived: each organization route's declared permission middleware is honoured for every
 *     default role (GET pages render or 403; denied writes are 403 before any validation);
 *  2. pinned: the business expectations per role (PROJECT_ARCHITECTURE.md §7) are written out,
 *     so a catalogue or seeding change that quietly widens a role fails here.
 */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    /** @var array<string, User> */
    private array $users = [];

    /**
     * Pages per role: true = allowed, false = 403.
     *
     * @var array<string, array<string, bool>>
     */
    private const PINNED = [
        'admin' => [
            '/dashboard' => true, '/leads' => true, '/leads/create' => true, '/followups' => true,
            '/assignments' => true, '/reviews' => true, '/corrections' => true, '/imports' => true,
            '/imports/create' => true, '/exports' => true, '/reports' => true, '/users' => true,
            '/users/create' => true, '/roles' => true, '/teams' => true, '/teams/create' => true,
            '/lead-settings' => true, '/custom-fields' => true, '/audit-log' => true, '/organization/settings' => true,
        ],
        'manager' => [
            '/dashboard' => true, '/leads' => true, '/followups' => true, '/assignments' => true,
            '/reviews' => true, '/corrections' => true, '/exports' => true, '/reports' => true, '/teams' => true,
            '/leads/create' => false, '/imports/create' => false, '/users/create' => false, '/roles' => false,
            '/teams/create' => false, '/lead-settings' => false, '/custom-fields' => false,
            '/audit-log' => false, '/organization/settings' => false,
        ],
        'telecaller' => [
            '/dashboard' => true, '/leads' => true, '/followups' => true, '/reports' => true,
            '/leads/create' => false, '/assignments' => false, '/reviews' => false, '/corrections' => false,
            '/imports' => false, '/imports/create' => false, '/exports' => false, '/users' => false,
            '/users/create' => false, '/roles' => false, '/teams/create' => false, '/lead-settings' => false,
            '/custom-fields' => false, '/audit-log' => false, '/organization/settings' => false,
        ],
    ];

    /**
     * Routes whose middleware lets a role in but whose controller narrows further, by design.
     * uri => roles refused in-controller.
     *
     * @var array<string, list<string>>
     */
    private const REFINED = [
        // Decision M: telecallers may read their own report but never take a bulk file of it.
        'reports/performance.csv' => ['telecaller'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->org = $org = Organization::factory()->create();

        $this->asTenant($org, function () {
            $this->users = [
                'admin' => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(),
                'manager' => User::factory()->withSystemRole(Role::SALES_MANAGER)->create(),
                'telecaller' => User::factory()->withSystemRole(Role::TELECALLER)->create(),
            ];

            $team = Team::factory()->create();
            TeamMember::factory()->manager()->create(['team_id' => $team->id, 'user_id' => $this->users['manager']->id]);
            TeamMember::factory()->create(['team_id' => $team->id, 'user_id' => $this->users['telecaller']->id]);
        });
    }

    public function test_pinned_page_expectations_per_role(): void
    {
        foreach (self::PINNED as $role => $pages) {
            foreach ($pages as $uri => $allowed) {
                $status = $this->actingAs($this->users[$role])->get($uri)->getStatusCode();

                $allowed
                    ? $this->assertSame(200, $status, "{$role} should open {$uri}, got {$status}.")
                    : $this->assertSame(403, $status, "{$role} must not open {$uri}, got {$status}.");
            }
        }
    }

    public function test_every_organization_route_honours_its_declared_permissions(): void
    {
        $checked = 0;

        foreach ($this->organizationRoutes() as $route) {
            $requirements = $this->requirementsOf($route);

            foreach ($this->users as $role => $user) {
                // Decide on a fresh copy inside the tenant context, so the request below starts from a clean model.
                $allowed = $this->asTenant($this->org, fn () => collect($requirements)->every(fn (callable $check) => $check($user->fresh())))
                    && ! in_array($role, self::REFINED[$route->uri()] ?? [], true);

                foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                    if ($allowed && $method !== 'GET') {
                        continue; // writes by permitted users are covered by the feature tests
                    }

                    $status = $this->actingAs($user->fresh())->json($method, '/'.$route->uri(), [])->getStatusCode();

                    $allowed
                        ? $this->assertSame(200, $status, "{$role}: GET {$route->uri()} answered {$status}.")
                        : $this->assertSame(403, $status, "{$role}: {$method} {$route->uri()} answered {$status}, expected 403.");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(60, $checked);
    }

    /**
     * Organization routes with no record parameter.
     *
     * @return list<RoutingRoute>
     */
    private function organizationRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RoutingRoute $route) => in_array('organization', $route->gatherMiddleware(), true) && $route->parameterNames() === [],
        ));
    }

    /**
     * The route's permission:/can: middleware as checks against a user.
     *
     * @return list<callable(User): bool>
     */
    private function requirementsOf(RoutingRoute $route): array
    {
        $checks = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (str_starts_with($middleware, 'permission:')) {
                $any = explode('|', substr($middleware, strlen('permission:')));
                $checks[] = fn (User $user) => $user->hasAnyPermission($any);
            } elseif (str_starts_with($middleware, 'can:')) {
                [$ability, $model] = array_pad(explode(',', substr($middleware, strlen('can:')), 2), 2, null);
                $checks[] = fn (User $user) => $user->can($ability, $model);
            }
        }

        return $checks;
    }
}
