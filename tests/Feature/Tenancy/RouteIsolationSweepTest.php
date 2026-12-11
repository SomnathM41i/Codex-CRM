<?php

namespace Tests\Feature\Tenancy;

use App\Enums\CorrectionStatus;
use App\Enums\ExportScope;
use App\Enums\ExportStatus;
use App\Enums\ImportStatus;
use App\Models\CustomFieldDefinition;
use App\Models\DataExport;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadCorrectionRequest;
use App\Models\LeadFollowup;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SupportSession;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 11 hardening: walks the real route table, so a new route is covered (or the test fails
 * and names it) without anyone remembering to add a case.
 *
 *  - every organization route that takes a record id refuses another organization's record
 *    (403/404, never a page, a redirect or a validation round-trip) and changes nothing there;
 *  - area middleware is declared on every route (organization area: auth + organization;
 *    platform area: auth + platform + a can: ability);
 *  - organization staff cannot reach the platform area at all.
 */
class RouteIsolationSweepTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $adminB;

    /** @var array<string, int|string> route parameter => a record id that belongs to organization A */
    private array $foreignIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create();
        $this->orgB = Organization::factory()->create();

        $this->adminB = $this->asTenant($this->orgB, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());

        $this->asTenant($this->orgA, function () {
            $this->adminA = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
            $telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create();
            $team = Team::factory()->create();
            $member = TeamMember::factory()->create(['team_id' => $team->id, 'user_id' => $telecaller->id]);
            $lead = Lead::factory()->create();
            $followup = LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $telecaller->id]);

            $correction = LeadCorrectionRequest::query()->create([
                'lead_id' => $lead->id, 'requested_by' => $telecaller->id, 'field' => 'phone',
                'current_value' => '1', 'proposed_value' => '2', 'reason' => 'typo', 'status' => CorrectionStatus::Pending,
            ]);
            $field = CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'sweep_field', 'label' => 'Sweep', 'type' => 'text', 'sort_order' => 99,
            ]);
            $import = LeadImport::query()->create([
                'uploaded_by' => $this->adminA->id, 'original_filename' => 'a.csv', 'stored_path' => 'imports/a.csv',
                'file_hash' => str_repeat('a', 64), 'file_type' => 'csv', 'status' => ImportStatus::Mapping,
            ]);
            $export = DataExport::query()->create([
                'requested_by' => $this->adminA->id, 'type' => 'leads', 'scope' => ExportScope::Organization,
                'filters' => [], 'status' => ExportStatus::Completed, 'file_path' => 'exports/a.csv', 'expires_at' => now()->addDay(),
            ]);
            $category = LeadCategory::query()->create(['name' => 'Sweep', 'slug' => 'sweep', 'sort_order' => 1, 'is_active' => true]);

            $this->foreignIds = [
                'lead' => $lead->id,
                'followup' => $followup->id,
                'correction' => $correction->id,
                'field' => $field->id,
                'import' => $import->id,
                'export' => $export->id,
                'category' => $category->id,
                'source' => LeadSource::query()->value('id'),
                'status' => LeadStatus::query()->value('id'),
                'role' => Role::query()->forOrganization($this->orgA)->where('system_key', Role::TELECALLER)->value('id'),
                'team' => $team->id,
                'member' => $member->id,
                'user' => $telecaller->id,
            ];
        });

        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId, 'type' => 'sweep', 'notifiable_type' => $this->adminA->getMorphClass(),
            'notifiable_id' => $this->adminA->id, 'data' => json_encode(['url' => '/dashboard']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->foreignIds['notification'] = $notificationId;
    }

    public function test_every_record_route_refuses_another_organizations_record(): void
    {
        $before = $this->snapshotOf($this->orgA);
        $checked = 0;

        foreach ($this->routes() as $route) {
            $names = $route->parameterNames();

            if ($names === [] || ! $this->isTenantRoute($route)) {
                continue;
            }

            $missing = array_diff($names, array_keys($this->foreignIds));
            $this->assertSame([], $missing, "Route [{$route->uri()}] takes a parameter this sweep has no foreign record for: ".implode(', ', $missing));

            foreach ($this->methodsOf($route) as $method) {
                $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $this->foreignIds[$m[1]], $route->uri());
                $response = $this->actingAs($this->adminB)->json($method, $uri, $this->payload());

                $this->assertContains($response->status(), [403, 404], "{$method} {$uri} answered {$response->status()} for another organization's admin.");
                $checked++;
            }
        }

        $this->assertGreaterThan(40, $checked, 'The sweep ran over suspiciously few routes.');
        $this->assertSame($before, $this->snapshotOf($this->orgA), "A cross-tenant request changed organization A's data.");
        $this->assertNull(DB::table('notifications')->where('id', $this->foreignIds['notification'])->value('read_at'));
    }

    public function test_the_sweep_ids_are_real_records_for_their_own_organization(): void
    {
        // Control for the sweep above: the same GET routes work for organization A's own admin,
        // so a 404 there means "another organization", not "this id does not exist".
        $checked = 0;

        foreach ($this->routes() as $route) {
            if ($route->parameterNames() === [] || ! $this->isTenantRoute($route) || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $this->foreignIds[$m[1]], $route->uri());
            $status = $this->actingAs($this->adminA)->get($uri)->getStatusCode();

            $this->assertNotContains($status, [403, 404], "GET {$uri} answered {$status} for its own organization's admin.");
            $checked++;
        }

        $this->assertGreaterThan(8, $checked);
    }

    public function test_area_middleware_is_declared_on_every_route(): void
    {
        $public = ['/', 'up', 'register', 'login', 'logout', 'forgot-password', 'reset-password', 'reset-password/{token}', 'two-factor-challenge', 'storage/{path}',
            // Deployment console: gated by CRM_DEPLOY_KEY instead of a login (DeployConsoleTest).
            'deploy', 'deploy/unlock', 'deploy/lock', 'deploy/run/{action}'];

        foreach ($this->routes() as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            $action = (string) $route->getActionName();

            if (str_starts_with($uri, '_') || in_array($uri, $public, true)) {
                continue;
            }

            $this->assertTrue(
                (bool) array_filter($middleware, fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:'))),
                "Route [{$uri}] is reachable without signing in.",
            );

            if (str_contains($action, 'Controllers\\Organization\\')) {
                $this->assertContains('organization', $middleware, "Organization route [{$uri}] lacks the organization middleware.");
            }

            if (str_starts_with($uri, 'platform') || str_contains($action, 'Controllers\\Platform\\')) {
                $this->assertContains('platform', $middleware, "Platform route [{$uri}] lacks the platform middleware.");
                $this->assertNotEmpty(
                    array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'can:platform.')),
                    "Platform route [{$uri}] has no platform ability check.",
                );
            }
        }
    }

    public function test_organization_staff_cannot_reach_any_platform_route(): void
    {
        $session = $this->tenant()->runWithoutTenant(function () {
            $platform = User::factory()->platformAdmin()->create();
            $session = new SupportSession(['reason' => 'sweep', 'started_at' => now(), 'expires_at' => now()->addHour()]);
            $session->forceFill(['platform_user_id' => $platform->id, 'organization_id' => $this->orgB->id])->save();

            return $session;
        });
        $ids = ['organization' => $this->orgB->id, 'supportSession' => $session->id];

        foreach ($this->routes() as $route) {
            if (! str_starts_with($route->uri(), 'platform')) {
                continue;
            }

            foreach ($this->methodsOf($route) as $method) {
                $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $ids[$m[1]], $route->uri());
                $response = $this->actingAs($this->adminB)->json($method, $uri, $this->payload());

                $this->assertContains($response->status(), [403, 404], "{$method} {$uri} answered {$response->status()} for an organization admin.");
            }
        }

        $this->assertTrue($this->orgB->fresh()->isActive());
    }

    public function test_an_organization_id_in_the_request_body_is_ignored(): void
    {
        $status = $this->asTenant($this->orgB, fn () => LeadStatus::query()->where('is_default', true)->value('id'));

        $this->actingAs($this->adminB)->post('/leads', [
            'organization_id' => $this->orgA->id,
            'name' => 'Smuggled lead',
            'phone' => '+919800000123',
            'lead_status_id' => $status,
        ]);
        $this->actingAs($this->adminB)->post('/teams', ['organization_id' => $this->orgA->id, 'name' => 'Smuggled team']);

        $this->tenant()->runWithoutTenant(function () {
            $this->assertFalse(Lead::query()->where('organization_id', $this->orgA->id)->where('name', 'Smuggled lead')->exists());
            $this->assertFalse(Team::query()->where('organization_id', $this->orgA->id)->where('name', 'Smuggled team')->exists());
            $this->assertTrue(Team::query()->where('organization_id', $this->orgB->id)->where('name', 'Smuggled team')->exists());
        });
    }

    /**
     * @return list<RoutingRoute>
     */
    private function routes(): array
    {
        return array_values(Route::getRoutes()->getRoutes());
    }

    private function isTenantRoute(RoutingRoute $route): bool
    {
        $middleware = $route->gatherMiddleware();

        return in_array('organization', $middleware, true) || $route->uri() === 'notifications/{notification}/open';
    }

    /**
     * @return list<string>
     */
    private function methodsOf(RoutingRoute $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
    }

    /**
     * A body that passes most validation, so a leaking route would answer 2xx/3xx rather than 422.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'reason' => 'Cross-tenant sweep', 'note' => 'sweep', 'name' => 'Sweep', 'label' => 'Sweep',
            'approve' => true, 'decision' => 'approve', 'days' => 1, 'password' => 'Sweep-password-123',
            'password_confirmation' => 'Sweep-password-123', 'scheduled_at' => now()->addDay()->toIso8601String(),
        ];
    }

    /**
     * Fingerprint of every row the organization owns, in every table that carries organization_id.
     *
     * @return array<string, string>
     */
    private function snapshotOf(Organization $organization): array
    {
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->where('column_name', 'organization_id')
            ->selectRaw('table_name as t')->orderBy('t')
            ->pluck('t');

        return $tables->mapWithKeys(fn (string $table) => [
            $table => md5(DB::table($table)->where('organization_id', $organization->id)->orderBy(DB::raw('1'))->get()->toJson()),
        ])->all();
    }
}
