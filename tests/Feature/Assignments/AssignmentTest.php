<?php

namespace Tests\Feature\Assignments;

use App\Enums\AssignmentBatchMethod;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Models\LeadAssignmentBatch;
use App\Models\LeadCategory;
use App\Models\LeadFollowup;
use App\Models\LeadFollowupTransfer;
use App\Models\LeadReview;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Phase 6: assign, allocate, distribute, round-robin, quantity, extend, revoke, reassign,
 * return allocation — with the authority and concurrency rules of §5.5.
 */
class AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $managerA;

    private User $managerB;

    private User $tc1;

    private User $tc2;

    private User $tc3;

    private Team $teamA;

    private Team $teamB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');

        $this->org = Organization::factory()->create(['default_country' => 'IN', 'settings' => ['default_assignment_days' => 3]]);

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(['name' => 'Admin']);
            $this->managerA = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager A']);
            $this->managerB = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager B']);
            $this->tc1 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc One']);
            $this->tc2 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc Two']);
            $this->tc3 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc Three']);

            $this->teamA = Team::factory()->create(['name' => 'Team A']);
            $this->teamB = Team::factory()->create(['name' => 'Team B']);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamA->id, 'user_id' => $this->managerA->id]);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamB->id, 'user_id' => $this->managerB->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->tc1->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->tc2->id]);
            TeamMember::factory()->create(['team_id' => $this->teamB->id, 'user_id' => $this->tc3->id]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers --------------------------------------------------------------------------

    /** @return list<Lead> */
    private function leads(int $count, array $attributes = []): array
    {
        return $this->asTenant($this->org, fn () => Lead::factory()->count($count)->create($attributes)->all());
    }

    /** @param  list<Lead>  $leads */
    private function ids(array $leads): array
    {
        return array_map(fn (Lead $l) => $l->id, $leads);
    }

    private function fresh(Lead $lead): Lead
    {
        return $this->asTenant($this->org, fn () => Lead::query()->findOrFail($lead->id));
    }

    private function current(Lead $lead): LeadAssignment
    {
        return $this->asTenant($this->org, fn () => LeadAssignment::query()->findOrFail($this->fresh($lead)->current_assignment_id));
    }

    private function assign(User $actor, array $payload)
    {
        return $this->actingAs($actor)->post(route('assignments.store'), [
            'kind' => 'telecaller', 'source' => 'pool', 'mode' => 'selection', ...$payload,
        ]);
    }

    // ---- assign -----------------------------------------------------------------------------

    public function test_admin_assigns_selected_leads_in_rotation(): void
    {
        $leads = $this->leads(3);

        $this->assign($this->admin, ['lead_ids' => $this->ids($leads), 'recipients' => [$this->tc1->id, $this->tc2->id], 'days' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $assignees = array_map(fn (Lead $l) => (int) $this->current($l)->assignee_id, $leads);
        $this->assertSame([$this->tc1->id, $this->tc2->id, $this->tc1->id], $assignees);

        $first = $this->current($leads[0]);
        $this->assertSame(AssignmentKind::Telecaller, $first->kind);
        $this->assertSame((int) $this->teamA->id, (int) $first->team_id);
        $this->assertTrue($first->expires_at->equalTo(now()->addDays(2)));
        $this->assertTrue($first->original_expires_at->equalTo(now()->addDays(2)));
        $this->assertSame(LeadAssignmentState::Assigned, $this->fresh($leads[0])->assignment_state);

        $this->asTenant($this->org, function () use ($leads) {
            $batch = LeadAssignmentBatch::query()->sole();
            $this->assertSame(AssignmentBatchMethod::Selection, $batch->method);
            $this->assertSame(3, $batch->lead_count);
            $this->assertSame(3, LeadActivity::query()->where('type', LeadActivityType::Assigned->value)->count());
            $this->assertSame((int) $this->teamA->id, (int) LeadActivity::query()->where('lead_id', $leads[0]->id)->where('type', 'assigned')->value('team_id'));
            $this->assertTrue(AuditLog::query()->where('action', 'leads.assigned')->exists());
        });

        // The telecaller can work the lead at once.
        $this->actingAs($this->tc1)->get(route('leads.show', $leads[0]))->assertOk();
        $this->actingAs($this->tc2)->get(route('leads.show', $leads[0]))->assertNotFound();
    }

    public function test_the_organization_default_duration_applies(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id], 'manual' => true])->assertSessionHasNoErrors();

        $this->assertTrue($this->current($lead)->expires_at->equalTo(now()->addDays(3)));
        $this->assertSame(AssignmentBatchMethod::Manual, $this->asTenant($this->org, fn () => LeadAssignmentBatch::query()->sole()->method));

        [$other] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$other->id], 'recipients' => [$this->tc1->id], 'days' => 366])->assertSessionHasErrors('days');
        $this->assertSame(LeadAssignmentState::Available, $this->fresh($other)->assignment_state);
    }

    public function test_leads_that_are_no_longer_available_are_skipped(): void
    {
        $leads = $this->leads(3);
        $this->assign($this->admin, ['lead_ids' => [$leads[0]->id], 'recipients' => [$this->tc1->id]])->assertSessionHasNoErrors();

        $foreign = $this->asTenant(Organization::factory()->create(), fn () => Lead::factory()->create());

        $this->assign($this->admin, ['lead_ids' => [...$this->ids($leads), $foreign->id], 'recipients' => [$this->tc2->id]])
            ->assertSessionHas('warning');

        $this->assertSame((int) $this->tc1->id, (int) $this->current($leads[0])->assignee_id);
        $this->assertSame((int) $this->tc2->id, (int) $this->current($leads[1])->assignee_id);
        $this->assertNull($foreign->fresh()->current_assignment_id);
        $this->assertSame(1, $this->asTenant($this->org, fn () => LeadAssignment::query()->where('lead_id', $leads[0]->id)->count()));
    }

    public function test_quantity_mode_takes_matching_leads_oldest_first(): void
    {
        $category = $this->asTenant($this->org, fn () => LeadCategory::query()->create(['name' => 'Gold', 'slug' => 'gold']));
        $gold = $this->leads(5, ['lead_category_id' => $category->id]);
        $this->leads(3);

        $this->actingAs($this->admin)->get(route('assignments.index', ['filters' => ['category' => [$category->id]]]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('organization/assignments/index')->where('available', 5));

        $this->assign($this->admin, ['mode' => 'quantity', 'per_person' => 2, 'recipients' => [$this->tc1->id, $this->tc2->id],
            'filters' => ['category' => [$category->id]]])->assertSessionHasNoErrors();

        $assigned = $this->asTenant($this->org, fn () => Lead::query()->where('assignment_state', 'assigned')->orderBy('id')->pluck('id')->all());
        $this->assertSame(array_slice($this->ids($gold), 0, 4), $assigned);
        $this->assertSame(AssignmentBatchMethod::Quantity, $this->asTenant($this->org, fn () => LeadAssignmentBatch::query()->sole()->method));
    }

    public function test_round_robin_continues_where_the_team_left_off(): void
    {
        $first = $this->leads(3);
        $this->assign($this->admin, ['lead_ids' => $this->ids($first), 'team_id' => $this->teamA->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->tc1->id, $this->tc2->id, $this->tc1->id], array_map(fn (Lead $l) => (int) $this->current($l)->assignee_id, $first));

        $second = $this->leads(2);
        $this->assign($this->admin, ['lead_ids' => $this->ids($second), 'team_id' => $this->teamA->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->tc2->id, $this->tc1->id], array_map(fn (Lead $l) => (int) $this->current($l)->assignee_id, $second));
    }

    public function test_recipients_are_checked_on_the_server(): void
    {
        [$lead] = $this->leads(1);
        $outsider = $this->asTenant(Organization::factory()->create(), fn () => User::factory()->withSystemRole(Role::TELECALLER)->create());
        $teamless = $this->asTenant($this->org, fn () => User::factory()->withSystemRole(Role::TELECALLER)->create());

        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$outsider->id]])->assertSessionHasErrors('recipients');
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$teamless->id]])->assertSessionHasErrors('recipients');
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->managerA->id]])->assertSessionHasErrors('recipients');
        $this->assertSame(LeadAssignmentState::Available, $this->fresh($lead)->assignment_state);

        // Managers cannot take leads from the pool; telecallers cannot hand out leads at all.
        $this->assign($this->managerA, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id]])->assertForbidden();
        $this->assign($this->tc1, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id]])->assertForbidden();
        $this->actingAs($this->tc1)->get(route('assignments.index'))->assertForbidden();
    }

    // ---- allocate and distribute ---------------------------------------------------------------

    public function test_a_manager_distributes_an_allocation_only_to_their_own_teams(): void
    {
        $leads = $this->leads(2);
        $this->assign($this->admin, ['kind' => 'manager_allocation', 'lead_ids' => $this->ids($leads), 'recipients' => [$this->managerA->id]])
            ->assertSessionHasNoErrors();

        $allocation = $this->current($leads[0]);
        $this->assertSame(AssignmentKind::ManagerAllocation, $allocation->kind);
        $this->assertNull($allocation->expires_at);
        $this->assertSame(LeadAssignmentState::Allocated, $this->fresh($leads[0])->assignment_state);
        $this->actingAs($this->managerA)->get(route('leads.show', $leads[0]))->assertOk();
        $this->actingAs($this->managerB)->get(route('leads.show', $leads[0]))->assertNotFound();

        // Not to another team's telecaller, and manager B cannot distribute A's allocation.
        $this->assign($this->managerA, ['source' => 'allocation', 'lead_ids' => [$leads[0]->id], 'recipients' => [$this->tc3->id]])
            ->assertSessionHasErrors('recipients');
        $this->assign($this->managerB, ['source' => 'allocation', 'lead_ids' => [$leads[0]->id], 'recipients' => [$this->tc3->id]])
            ->assertSessionHas('warning');

        $this->assign($this->managerA, ['source' => 'allocation', 'lead_ids' => $this->ids($leads), 'recipients' => [$this->tc1->id]])
            ->assertSessionHasNoErrors();

        $new = $this->current($leads[0]);
        $this->assertSame((int) $this->tc1->id, (int) $new->assignee_id);
        $this->assertSame((int) $allocation->id, (int) $new->previous_assignment_id);
        $allocation->refresh();
        $this->assertSame(AssignmentStatus::Distributed, $allocation->status);
        $this->assertSame(AssignmentEndReason::Distributed, $allocation->end_reason);
        $this->assertTrue($this->asTenant($this->org, fn () => LeadActivity::query()->where('lead_id', $leads[0]->id)->where('type', 'distributed')->exists()));
    }

    public function test_an_allocation_goes_back_to_the_pool(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['kind' => 'manager_allocation', 'lead_ids' => [$lead->id], 'recipients' => [$this->managerA->id]]);

        $this->actingAs($this->managerA)->post(route('leads.allocation.return', $lead), ['reason' => 'Too many leads'])->assertRedirect(route('leads.index'));

        $fresh = $this->fresh($lead);
        $this->assertSame(LeadAssignmentState::Available, $fresh->assignment_state);
        $this->assertNull($fresh->current_assignment_id);
        $this->assertSame(AssignmentStatus::Returned, $this->asTenant($this->org, fn () => LeadAssignment::query()->where('lead_id', $lead->id)->sole()->status));
    }

    // ---- extend, revoke, reassign ----------------------------------------------------------------

    public function test_extend_keeps_the_original_expiry(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id], 'days' => 3]);

        $this->actingAs($this->managerB)->post(route('leads.assignment.extend', $lead), ['days' => 2, 'reason' => 'More time'])->assertNotFound();
        $this->actingAs($this->managerA)->post(route('leads.assignment.extend', $lead), ['days' => 2, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->managerA)->post(route('leads.assignment.extend', $lead), ['days' => 2, 'reason' => 'Customer travelling'])
            ->assertSessionHasNoErrors();

        $assignment = $this->current($lead);
        $this->assertTrue($assignment->expires_at->equalTo(now()->addDays(5)));
        $this->assertTrue($assignment->original_expires_at->equalTo(now()->addDays(3)));
        $this->assertSame(1, (int) $assignment->extension_count);
        $this->assertTrue($this->asTenant($this->org, fn () => AuditLog::query()->where('action', 'assignment.extended')->exists()));
    }

    public function test_revoke_sends_the_lead_to_review_hold_or_pool(): void
    {
        [$toReview, $toHold, $toPool] = $leads = $this->leads(3);
        $this->assign($this->admin, ['lead_ids' => $this->ids($leads), 'recipients' => [$this->tc1->id]]);

        $this->actingAs($this->managerA)->post(route('leads.assignment.revoke', $toReview), ['reason' => 'Not calling', 'destination' => 'review'])->assertSessionHasNoErrors();
        $this->actingAs($this->managerA)->post(route('leads.assignment.revoke', $toHold), ['reason' => 'Customer abroad', 'destination' => 'hold'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('leads.assignment.revoke', $toPool), ['reason' => 'Wrong team', 'destination' => 'pool'])->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () use ($toReview, $toHold, $toPool) {
            $review = LeadReview::query()->where('lead_id', $toReview->id)->sole();
            $this->assertSame(ReviewStatus::Pending, $review->status);
            $this->assertSame((int) $this->teamA->id, (int) $review->team_id);
            $this->assertSame(LeadAssignmentState::PendingReview, $toReview->fresh()->assignment_state);

            $hold = LeadReview::query()->where('lead_id', $toHold->id)->sole();
            $this->assertSame(ReviewStatus::OnHold, $hold->status);
            $this->assertSame((int) $this->managerA->id, (int) $toHold->fresh()->held_by);

            $this->assertSame(LeadAssignmentState::Available, $toPool->fresh()->assignment_state);
            $this->assertFalse(LeadReview::query()->where('lead_id', $toPool->id)->exists());

            $this->assertSame(3, LeadAssignment::query()->where('status', AssignmentStatus::Revoked->value)->where('end_reason', 'revoked')->count());
        });

        // The telecaller loses access immediately; manager A still sees the reviewed lead.
        foreach ($leads as $lead) {
            $this->actingAs($this->tc1)->get(route('leads.show', $lead))->assertNotFound();
        }
        $this->actingAs($this->managerA)->get(route('leads.show', $toReview))->assertOk();

        // Nothing left to revoke.
        $this->actingAs($this->managerA)->post(route('leads.assignment.revoke', $toReview), ['reason' => 'Again', 'destination' => 'review'])
            ->assertSessionHasErrors('lead');
    }

    public function test_bulk_revoke_skips_leads_outside_the_managers_teams(): void
    {
        $teamALeads = $this->leads(2);
        $teamBLead = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => $this->ids($teamALeads), 'recipients' => [$this->tc1->id]]);
        $this->assign($this->admin, ['lead_ids' => $this->ids($teamBLead), 'recipients' => [$this->tc3->id]]);

        $this->actingAs($this->managerA)->post(route('assignments.revoke'), [
            'lead_ids' => [...$this->ids($teamALeads), ...$this->ids($teamBLead)], 'reason' => 'Rebalancing', 'destination' => 'review',
        ])->assertSessionHas('warning');

        $this->assertSame(LeadAssignmentState::PendingReview, $this->fresh($teamALeads[0])->assignment_state);
        $this->assertSame(LeadAssignmentState::Assigned, $this->fresh($teamBLead[0])->assignment_state);
    }

    public function test_reassign_moves_pending_followups_and_keeps_history(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id]]);
        $old = $this->current($lead);

        [$pending, $overdue, $done] = $this->asTenant($this->org, fn () => [
            LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $this->tc1->id, 'assignment_id' => $old->id, 'origin_assignment_id' => $old->id]),
            LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $this->tc1->id, 'assignment_id' => $old->id, 'scheduled_at' => now()->subDay()]),
            LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $this->tc1->id, 'assignment_id' => $old->id, 'status' => FollowupStatus::Completed]),
        ]);

        $this->actingAs($this->managerA)->post(route('leads.assignment.reassign', $lead), ['telecaller_id' => $this->tc3->id, 'reason' => 'Other team'])
            ->assertSessionHasErrors('telecaller_id');
        $this->actingAs($this->managerA)->post(route('leads.assignment.reassign', $lead), ['telecaller_id' => $this->tc2->id, 'reason' => 'Tc One on leave'])
            ->assertSessionHasNoErrors();

        $new = $this->current($lead);
        $this->assertSame((int) $this->tc2->id, (int) $new->assignee_id);
        $this->assertSame((int) $old->id, (int) $new->previous_assignment_id);
        $old->refresh();
        $this->assertSame(AssignmentStatus::Revoked, $old->status);
        $this->assertSame(AssignmentEndReason::Reassigned, $old->end_reason);

        $this->asTenant($this->org, function () use ($pending, $overdue, $done, $new) {
            foreach ([$pending, $overdue] as $followup) {
                $followup->refresh();
                $this->assertSame((int) $this->tc2->id, (int) $followup->assigned_to);
                $this->assertSame((int) $new->id, (int) $followup->assignment_id);
                $this->assertSame((int) $this->tc1->id, (int) $followup->created_by);
            }
            $this->assertSame((int) $this->tc1->id, (int) $done->fresh()->assigned_to);
            $this->assertSame(2, LeadFollowupTransfer::query()->count());
        });

        $this->actingAs($this->tc1)->get(route('leads.show', $lead))->assertNotFound();
        $this->actingAs($this->tc2)->get(route('leads.show', $lead))->assertOk();
    }

    public function test_assigning_from_the_pool_picks_up_parked_followups(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id]]);
        $followup = $this->asTenant($this->org, fn () => LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $this->tc1->id, 'assignment_id' => $this->current($lead)->id]));
        $this->actingAs($this->admin)->post(route('leads.assignment.revoke', $lead), ['reason' => 'Back to pool', 'destination' => 'pool']);

        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc3->id]])->assertSessionHasNoErrors();

        $this->assertSame((int) $this->tc3->id, (int) $this->asTenant($this->org, fn () => $followup->fresh()->assigned_to));
    }

    public function test_the_database_refuses_a_second_open_assignment(): void
    {
        [$lead] = $this->leads(1);
        $this->assign($this->admin, ['lead_ids' => [$lead->id], 'recipients' => [$this->tc1->id]]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->asTenant($this->org, fn () => LeadAssignment::factory()->create([
            'lead_id' => $lead->id, 'assignee_id' => $this->tc2->id, 'assigned_by' => $this->admin->id, 'team_id' => $this->teamA->id,
        ]));
    }
}
