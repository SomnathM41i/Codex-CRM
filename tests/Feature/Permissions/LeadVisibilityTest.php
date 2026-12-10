<?php

namespace Tests\Feature\Permissions;

use App\Enums\AssignmentStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadVisibilityScope;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Enums\UserStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * VisibleLeadsQuery is the single definition of lead visibility (architecture §5.4, §5.8);
 * LeadPolicy builds on it.
 */
class LeadVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $managerA;

    private User $managerB;

    private User $telecaller;

    private Team $teamA;

    private Team $teamB;

    /** @var array<string, Lead> */
    private array $leads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
            $this->managerA = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $this->managerB = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $this->telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create();

            $this->teamA = Team::factory()->create();
            $this->teamB = Team::factory()->create();
            TeamMember::factory()->manager()->create(['team_id' => $this->teamA->id, 'user_id' => $this->managerA->id]);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamB->id, 'user_id' => $this->managerB->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->telecaller->id]);

            // Working: current, active, unexpired assignment to the telecaller under team A.
            $this->leads['working'] = $this->leadAssignedTo($this->telecaller, $this->teamA, now()->addDay());
            // Expired by the clock: status still 'active' because the scheduler has not run yet.
            $this->leads['expired'] = $this->leadAssignedTo($this->telecaller, $this->teamA, now()->subSecond());
            // Handled by team B only.
            $this->leads['teamB'] = $this->leadAssignedTo(User::factory()->withSystemRole(Role::TELECALLER)->create(), $this->teamB, now()->addDay());
            // Allocated to manager A (no team on the allocation).
            $this->leads['allocated'] = Lead::factory()->create();
            $allocation = LeadAssignment::factory()->managerAllocation()->create([
                'lead_id' => $this->leads['allocated']->id, 'assignee_id' => $this->managerA->id, 'assigned_by' => $this->admin->id,
            ]);
            $this->point($this->leads['allocated'], $allocation, LeadAssignmentState::Allocated);
            // In team A's review queue; the ended assignment itself carried no team.
            $this->leads['review'] = Lead::factory()->create();
            $ended = LeadAssignment::factory()->status(AssignmentStatus::ExpiredPendingReview)->create([
                'lead_id' => $this->leads['review']->id, 'assignee_id' => $this->telecaller->id,
                'assigned_by' => $this->admin->id, 'expires_at' => now()->subDay(),
            ]);
            LeadReview::query()->create([
                'lead_id' => $this->leads['review']->id, 'assignment_id' => $ended->id, 'trigger' => ReviewTrigger::Expired,
                'team_id' => $this->teamA->id, 'previous_user_id' => $this->telecaller->id, 'status' => ReviewStatus::Pending,
            ]);
            $this->point($this->leads['review'], $ended, LeadAssignmentState::PendingReview);
            // Still in the pool.
            $this->leads['pool'] = Lead::factory()->create();
        });
    }

    public function test_client_admin_sees_every_lead_of_the_organization(): void
    {
        $this->assertVisible($this->admin, array_keys($this->leads));
        $this->assertSame(LeadVisibilityScope::Organization, $this->visibility($this->admin));
    }

    public function test_manager_sees_team_history_allocations_and_team_reviews_only(): void
    {
        $this->assertVisible($this->managerA, ['working', 'expired', 'allocated', 'review']);
        $this->assertVisible($this->managerB, ['teamB']);
        $this->assertSame(LeadVisibilityScope::Team, $this->visibility($this->managerA));
    }

    public function test_manager_keeps_seeing_leads_that_moved_on_to_another_team(): void
    {
        $this->asTenant($this->org, function () {
            $lead = $this->leads['working'];
            $lead->currentAssignment->forceFill(['status' => AssignmentStatus::Revoked, 'ended_at' => now()])->save();
            $next = LeadAssignment::factory()->create([
                'lead_id' => $lead->id, 'assignee_id' => User::factory()->withSystemRole(Role::TELECALLER)->create()->id,
                'assigned_by' => $this->admin->id, 'team_id' => $this->teamB->id, 'previous_assignment_id' => $lead->current_assignment_id,
            ]);
            $this->point($lead, $next, LeadAssignmentState::Assigned);
        });

        $this->assertVisible($this->managerA, ['working', 'expired', 'allocated', 'review']);
        $this->assertVisible($this->managerB, ['teamB', 'working']);
        $this->assertVisible($this->telecaller, []);
    }

    public function test_a_manager_who_left_the_team_loses_its_leads(): void
    {
        $this->asTenant($this->org, fn () => TeamMember::query()
            ->where('user_id', $this->managerA->id)->update(['left_at' => now()]));

        // Only the open allocation to them personally remains.
        $this->assertVisible($this->managerA, ['allocated']);
    }

    public function test_telecaller_sees_only_the_lead_they_are_working_right_now(): void
    {
        $this->assertVisible($this->telecaller, ['working']);
        $this->assertSame(LeadVisibilityScope::Own, $this->visibility($this->telecaller));
    }

    public function test_access_ends_at_the_expiry_second_without_waiting_for_the_scheduler(): void
    {
        $this->travelTo($this->leads['working']->currentAssignment()->withoutGlobalScopes()->value('expires_at'));

        $this->assertVisible($this->telecaller, []);
    }

    public function test_removing_the_permission_from_the_role_removes_access(): void
    {
        $this->asTenant($this->org, fn () => Role::systemRole($this->org->id, Role::TELECALLER)->revokePermissionTo('leads.work'));

        $this->assertVisible($this->telecaller->fresh(), []);
        $this->assertSame(LeadVisibilityScope::None, $this->visibility($this->telecaller->fresh()));
    }

    public function test_inactive_users_see_nothing(): void
    {
        $this->admin->forceFill(['status' => UserStatus::Inactive])->save();

        $this->assertVisible($this->admin, []);
    }

    public function test_nothing_is_visible_outside_the_users_own_tenant_context(): void
    {
        $other = Organization::factory()->create();
        $otherAdmin = User::factory()->forOrganization($other)->withSystemRole(Role::CLIENT_ADMIN)->create();
        $this->asTenant($other, fn () => Lead::factory()->create());

        // The other organization's admin sees only its own lead, never ours.
        $this->assertSame(1, $this->asTenant($other, fn () => app(VisibleLeadsQuery::class)->for($otherAdmin)->count()));
        // Our admin evaluated inside the other tenant's context: fail closed.
        $this->assertSame(0, $this->asTenant($other, fn () => app(VisibleLeadsQuery::class)->for($this->admin)->count()));
        // And with no tenant context at all.
        $this->assertSame(0, app(VisibleLeadsQuery::class)->for($this->admin)->count());
    }

    public function test_platform_users_see_no_leads(): void
    {
        $platform = User::factory()->platformAdmin()->create();

        $this->assertSame(0, $this->asTenant($this->org, fn () => app(VisibleLeadsQuery::class)->for($platform)->count()));
    }

    public function test_policy_abilities_follow_visibility_and_permissions(): void
    {
        $this->asTenant($this->org, function () {
            $working = $this->leads['working'];
            $teamB = $this->leads['teamB'];

            // Telecaller: work the current lead, but not edit identity, and nothing on other leads.
            $this->assertTrue(Gate::forUser($this->telecaller)->allows('view', $working));
            $this->assertTrue(Gate::forUser($this->telecaller)->allows('logCommunication', $working));
            $this->assertFalse(Gate::forUser($this->telecaller)->allows('update', $working));
            $this->assertFalse(Gate::forUser($this->telecaller)->allows('updateIdentity', $working));
            $this->assertFalse(Gate::forUser($this->telecaller)->allows('view', $teamB));
            $this->assertFalse(Gate::forUser($this->telecaller)->allows('logCommunication', $this->leads['expired']));

            // Manager: edit and log on team leads, not on other teams' leads, never delete.
            $this->assertTrue(Gate::forUser($this->managerA)->allows('update', $working));
            $this->assertTrue(Gate::forUser($this->managerA)->allows('updateIdentity', $working));
            $this->assertTrue(Gate::forUser($this->managerA)->allows('logCommunication', $working));
            $this->assertFalse(Gate::forUser($this->managerA)->allows('view', $teamB));
            $this->assertFalse(Gate::forUser($this->managerA)->allows('delete', $working));

            // Admin: everything.
            $this->assertTrue(Gate::forUser($this->admin)->allows('delete', $teamB));
            $this->assertTrue(Gate::forUser($this->admin)->allows('create', Lead::class));
            $this->assertTrue(Gate::forUser($this->admin)->allows('viewAny', Lead::class));
        });
    }

    public function test_read_only_context_denies_every_write(): void
    {
        $this->tenant()->runAs($this->org, function () {
            $lead = $this->leads['working'];

            $this->assertTrue(Gate::forUser($this->admin)->allows('view', $lead));
            $this->assertFalse(Gate::forUser($this->admin)->allows('update', $lead));
            $this->assertFalse(Gate::forUser($this->admin)->allows('delete', $lead));
            $this->assertFalse(Gate::forUser($this->admin)->allows('create', Lead::class));
            $this->assertFalse(Gate::forUser($this->telecaller)->allows('logCommunication', $lead));
        }, readOnly: true);
    }

    private function leadAssignedTo(User $telecaller, Team $team, \DateTimeInterface $expiresAt): Lead
    {
        $lead = Lead::factory()->create();
        $assignment = LeadAssignment::factory()->create([
            'lead_id' => $lead->id, 'assignee_id' => $telecaller->id, 'assigned_by' => $this->admin->id,
            'team_id' => $team->id, 'expires_at' => $expiresAt, 'original_expires_at' => $expiresAt,
        ]);
        $this->point($lead, $assignment, LeadAssignmentState::Assigned);

        return $lead;
    }

    private function point(Lead $lead, LeadAssignment $assignment, LeadAssignmentState $state): void
    {
        $lead->forceFill(['current_assignment_id' => $assignment->id, 'assignment_state' => $state])->save();
    }

    /**
     * @param  list<string>  $expected  keys of $this->leads
     */
    private function assertVisible(User $user, array $expected): void
    {
        $visible = $this->asTenant($this->org, fn () => app(VisibleLeadsQuery::class)->for($user)->pluck('id')->all());
        $expectedIds = array_map(fn (string $key) => $this->leads[$key]->id, $expected);

        $this->assertEqualsCanonicalizing($expectedIds, $visible, 'Visible: '.implode(', ', array_keys(array_intersect(
            array_map(fn (Lead $l) => $l->id, $this->leads), $visible,
        ))));
    }

    private function visibility(User $user): LeadVisibilityScope
    {
        return $this->asTenant($this->org, fn () => app(VisibleLeadsQuery::class)->scope($user));
    }
}
