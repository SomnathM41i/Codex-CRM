<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Concerns\TenantAware;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Rules\TenantRule;
use App\Support\Tenancy\Exceptions\MissingTenantContextException;
use App\Support\Tenancy\Exceptions\ReadOnlyTenantContextException;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OrganizationIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create();
        $this->orgB = Organization::factory()->create();

        $this->asTenant($this->orgA, fn () => Lead::factory()->count(3)->create());
        $this->asTenant($this->orgB, fn () => Lead::factory()->count(2)->create());
    }

    public function test_tenant_queries_return_nothing_without_a_tenant_context(): void
    {
        $this->assertFalse($this->tenant()->hasTenant());
        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, LeadStatus::query()->count());
        $this->assertNull(Lead::query()->first());
    }

    public function test_each_organization_only_sees_its_own_records(): void
    {
        $this->asTenant($this->orgA, function () {
            $this->assertSame(3, Lead::query()->count());
            $this->assertTrue(Lead::query()->get()->every(fn (Lead $lead) => $lead->organization_id === $this->orgA->id));
        });

        $this->asTenant($this->orgB, function () {
            $this->assertSame(2, Lead::query()->count());
        });
    }

    public function test_a_record_of_another_organization_cannot_be_found_by_id(): void
    {
        $leadOfB = $this->asTenant($this->orgB, fn () => Lead::query()->firstOrFail());

        $this->asTenant($this->orgA, function () use ($leadOfB) {
            $this->assertNull(Lead::query()->find($leadOfB->id));
            $this->assertSame(0, Lead::query()->whereKey($leadOfB->id)->update(['name' => 'hijacked']));
        });

        $this->assertNotSame('hijacked', $this->asTenant($this->orgB, fn () => $leadOfB->fresh()->name));
    }

    public function test_bypass_sees_all_organizations_and_restores_the_previous_context(): void
    {
        $this->asTenant($this->orgA, function () {
            $this->assertSame(5, $this->tenant()->runWithoutTenant(fn () => Lead::query()->count()));
            $this->assertSame($this->orgA->id, $this->tenant()->id());
            $this->assertSame(3, Lead::query()->count());
        });
    }

    public function test_creating_fills_the_organization_from_the_context(): void
    {
        $team = $this->asTenant($this->orgA, fn () => Team::factory()->create());

        $this->assertSame($this->orgA->id, $team->organization_id);
    }

    public function test_creating_tenant_data_without_a_context_is_refused(): void
    {
        $this->expectException(MissingTenantContextException::class);

        Team::query()->create(['name' => 'Orphan team']);
    }

    public function test_creating_tenant_data_for_another_organization_is_refused(): void
    {
        $this->expectException(TenantMismatchException::class);

        $this->asTenant($this->orgA, function () {
            $team = new Team(['name' => 'Smuggled']);
            $team->organization_id = $this->orgB->id;
            $team->save();
        });
    }

    public function test_organization_id_cannot_be_changed(): void
    {
        $this->expectException(TenantMismatchException::class);

        $this->asTenant($this->orgA, function () {
            $lead = Lead::query()->firstOrFail();
            $lead->organization_id = $this->orgB->id;
            $lead->save();
        });
    }

    public function test_read_only_context_refuses_writes(): void
    {
        $this->expectException(ReadOnlyTenantContextException::class);

        $this->tenant()->runAs($this->orgA, function () {
            $lead = Lead::query()->firstOrFail();
            $lead->name = 'Changed in support mode';
            $lead->save();
        }, readOnly: true);
    }

    public function test_users_are_unfiltered_before_login_and_filtered_once_a_tenant_is_known(): void
    {
        $userA = User::factory()->forOrganization($this->orgA)->create();
        $userB = User::factory()->forOrganization($this->orgB)->create();

        // Login needs to find any user before the tenant is known.
        $this->assertNotNull(User::query()->find($userB->id));

        $this->asTenant($this->orgA, function () use ($userA, $userB) {
            $this->assertNotNull(User::query()->find($userA->id));
            $this->assertNull(User::query()->find($userB->id));
        });
    }

    public function test_route_model_binding_returns_404_for_another_organizations_record(): void
    {
        Route::middleware(['web', 'auth'])->get('/_tenancy-test/leads/{lead}', fn (Lead $lead) => ['id' => $lead->id]);

        $userA = User::factory()->forOrganization($this->orgA)->create();
        $leadOfA = $this->asTenant($this->orgA, fn () => Lead::query()->firstOrFail());
        $leadOfB = $this->asTenant($this->orgB, fn () => Lead::query()->firstOrFail());

        $this->actingAs($userA)->getJson("/_tenancy-test/leads/{$leadOfA->id}")
            ->assertOk()->assertJson(['id' => $leadOfA->id]);

        $this->actingAs($userA)->getJson("/_tenancy-test/leads/{$leadOfB->id}")
            ->assertNotFound();
    }

    public function test_the_tenant_comes_from_the_authenticated_user_not_from_request_input(): void
    {
        Route::middleware(['web', 'auth'])->get('/_tenancy-test/context', fn () => [
            'organization_id' => app(TenantContext::class)->id(),
            'leads' => Lead::query()->count(),
        ]);

        $userA = User::factory()->forOrganization($this->orgA)->create();

        $this->actingAs($userA)
            ->getJson("/_tenancy-test/context?organization_id={$this->orgB->id}", ['X-Organization-Id' => (string) $this->orgB->id])
            ->assertOk()
            ->assertJson(['organization_id' => $this->orgA->id, 'leads' => 3]);
    }

    public function test_platform_users_get_no_tenant_context(): void
    {
        Route::middleware(['web', 'auth'])->get('/_tenancy-test/context', fn () => [
            'organization_id' => app(TenantContext::class)->id(),
            'leads' => Lead::query()->count(),
        ]);

        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)->getJson('/_tenancy-test/context')
            ->assertOk()
            ->assertJson(['organization_id' => null, 'leads' => 0]);
    }

    public function test_queued_jobs_run_inside_the_organization_they_were_dispatched_for(): void
    {
        RecordsTenantLeadCount::$seen = [];

        RecordsTenantLeadCount::dispatch($this->orgB->id);
        RecordsTenantLeadCount::dispatch($this->orgA->id);

        $this->assertSame([[$this->orgB->id, 2], [$this->orgA->id, 3]], RecordsTenantLeadCount::$seen);
        $this->assertFalse($this->tenant()->hasTenant(), 'Job context must not leak after the job.');
    }

    public function test_tenant_exists_rule_rejects_ids_of_another_organization(): void
    {
        $userA = User::factory()->forOrganization($this->orgA)->create();
        $userB = User::factory()->forOrganization($this->orgB)->create();

        $this->asTenant($this->orgA, function () use ($userA, $userB) {
            $rules = ['user_id' => [TenantRule::exists('users')]];

            $this->assertTrue(Validator::make(['user_id' => $userA->id], $rules)->passes());
            $this->assertTrue(Validator::make(['user_id' => $userB->id], $rules)->fails());
        });

        // Without a tenant context nothing exists.
        $this->assertTrue(Validator::make(['user_id' => $userA->id], ['user_id' => [TenantRule::exists('users')]])->fails());
    }

    public function test_tenant_unique_rule_is_per_organization_and_refuses_to_run_without_a_context(): void
    {
        $this->asTenant($this->orgA, fn () => Team::factory()->create(['name' => 'Alpha']));

        $this->asTenant($this->orgA, function () {
            $this->assertTrue(Validator::make(['name' => 'Alpha'], ['name' => [TenantRule::unique('teams', 'name')]])->fails());
        });

        $this->asTenant($this->orgB, function () {
            $this->assertTrue(Validator::make(['name' => 'Alpha'], ['name' => [TenantRule::unique('teams', 'name')]])->passes());
        });

        $this->expectException(MissingTenantContextException::class);
        TenantRule::unique('teams', 'name');
    }
}

/**
 * Test job: records which organization it ran as and how many leads it could see.
 */
class RecordsTenantLeadCount implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAware;

    /** @var list<array{0: int|null, 1: int}> */
    public static array $seen = [];

    public function __construct(int $organizationId)
    {
        $this->organizationId = $organizationId;
    }

    public function handle(): void
    {
        self::$seen[] = [app(TenantContext::class)->id(), Lead::query()->count()];
    }
}
