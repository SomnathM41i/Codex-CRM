<?php

namespace Tests\Feature\Database;

use App\Enums\AssignmentStatus;
use App\Enums\PlatformRole;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\Organization;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business rules that the DATABASE itself guarantees (not just application code).
 */
class SchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
    }

    public function test_a_user_must_be_either_organization_staff_or_platform_staff(): void
    {
        $insert = fn (?int $orgId, ?string $platformRole) => DB::table('users')->insert([
            'organization_id' => $orgId,
            'platform_role' => $platformRole,
            'name' => 'X',
            'email' => uniqid().'@example.com',
            'password' => 'x',
        ]);

        $insert($this->org->id, null);
        $insert(null, PlatformRole::SuperAdmin->value);

        $this->assertConstraintViolation(fn () => $insert(null, null));
        $this->assertConstraintViolation(fn () => $insert($this->org->id, PlatformRole::SuperAdmin->value));
    }

    public function test_a_lead_can_have_only_one_open_assignment(): void
    {
        $this->asTenant($this->org, function () {
            $lead = Lead::factory()->create();
            $first = LeadAssignment::factory()->create(['lead_id' => $lead->id]);

            $this->assertConstraintViolation(fn () => LeadAssignment::factory()->create(['lead_id' => $lead->id]));

            // expired_pending_review still counts as open
            $first->update(['status' => AssignmentStatus::ExpiredPendingReview]);
            $this->assertConstraintViolation(fn () => LeadAssignment::factory()->create(['lead_id' => $lead->id]));

            // once reviewed, a NEW assignment (even to the same telecaller) is allowed; history grows
            $first->update(['status' => AssignmentStatus::ExpiredReviewed]);
            LeadAssignment::factory()->create([
                'lead_id' => $lead->id,
                'assignee_id' => $first->assignee_id,
                'previous_assignment_id' => $first->id,
            ]);

            $this->assertSame(2, $lead->assignments()->count());
            $this->assertSame(1, $lead->assignments()->open()->count());
        });
    }

    public function test_closed_assignments_do_not_block_each_other(): void
    {
        $this->asTenant($this->org, function () {
            $lead = Lead::factory()->create();

            foreach ([AssignmentStatus::Revoked, AssignmentStatus::ExpiredReviewed, AssignmentStatus::Closed, AssignmentStatus::Distributed] as $status) {
                LeadAssignment::factory()->status($status)->create(['lead_id' => $lead->id]);
            }

            $this->assertSame(4, $lead->assignments()->count());
            $this->assertSame(0, $lead->assignments()->open()->count());
            $this->assertNull(DB::table('lead_assignments')->where('lead_id', $lead->id)->whereNotNull('open_lead_id')->value('id'));
        });
    }

    public function test_a_telecaller_can_be_active_in_only_one_team_but_keeps_history(): void
    {
        $this->asTenant($this->org, function () {
            [$north, $south] = Team::factory()->count(2)->create();
            $telecaller = User::factory()->create();

            $membership = TeamMember::factory()->create(['team_id' => $north->id, 'user_id' => $telecaller->id]);

            $this->assertConstraintViolation(
                fn () => TeamMember::factory()->create(['team_id' => $south->id, 'user_id' => $telecaller->id])
            );

            // leaving the first team (history kept) allows joining another
            $membership->update(['left_at' => now()]);
            TeamMember::factory()->create(['team_id' => $south->id, 'user_id' => $telecaller->id]);

            $this->assertSame(2, $telecaller->teamMemberships()->count());
            $this->assertSame($south->id, $telecaller->activeTelecallerTeamId());
        });
    }

    public function test_a_manager_can_manage_several_teams_and_a_team_can_have_several_managers(): void
    {
        $this->asTenant($this->org, function () {
            [$north, $south] = Team::factory()->count(2)->create();
            [$managerOne, $managerTwo] = User::factory()->count(2)->create();

            TeamMember::factory()->manager()->create(['team_id' => $north->id, 'user_id' => $managerOne->id]);
            TeamMember::factory()->manager()->create(['team_id' => $south->id, 'user_id' => $managerOne->id]);
            TeamMember::factory()->manager()->create(['team_id' => $north->id, 'user_id' => $managerTwo->id]);

            $this->assertEqualsCanonicalizing([$north->id, $south->id], $managerOne->managedTeamIds());
            $this->assertSame(2, $north->activeManagers()->count());

            // but not two ACTIVE memberships of the same team
            $this->assertConstraintViolation(
                fn () => TeamMember::factory()->manager()->create(['team_id' => $north->id, 'user_id' => $managerOne->id])
            );
        });
    }

    public function test_mobile_numbers_are_unique_per_organization_only(): void
    {
        $other = Organization::factory()->create();

        $lead = $this->asTenant($this->org, fn () => Lead::factory()->create(['mobile_e164' => '+919876543210']));

        $this->assertConstraintViolation(
            fn () => $this->asTenant($this->org, fn () => Lead::factory()->create(['mobile_e164' => '+919876543210']))
        );

        // Same number in another organization is a different lead.
        $this->asTenant($other, fn () => Lead::factory()->create(['mobile_e164' => '+919876543210']));

        // A soft-deleted lead still blocks the duplicate (decision I).
        $this->asTenant($this->org, fn () => $lead->delete());
        $this->assertConstraintViolation(
            fn () => $this->asTenant($this->org, fn () => Lead::factory()->create(['mobile_e164' => '+919876543210']))
        );
    }

    public function test_history_cannot_be_orphaned_by_deleting_a_lead_row(): void
    {
        $this->asTenant($this->org, function () {
            $lead = Lead::factory()->create();
            LeadAssignment::factory()->status(AssignmentStatus::Revoked)->create(['lead_id' => $lead->id]);

            $this->assertConstraintViolation(fn () => DB::table('leads')->where('id', $lead->id)->delete());
        });
    }

    public function test_session_timezone_is_utc(): void
    {
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
    }

    private function assertConstraintViolation(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException $e) {
            // 23000 = integrity constraint (unique / FK); HY000 = CHECK constraint (MySQL 3819)
            $this->assertContains($e->getCode(), ['23000', 'HY000'], $e->getMessage());

            return;
        }

        $this->fail('Expected the database to reject this write.');
    }
}
