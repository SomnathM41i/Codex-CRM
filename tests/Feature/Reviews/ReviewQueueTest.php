<?php

namespace Tests\Feature\Reviews;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Models\LeadFollowup;
use App\Models\LeadFollowupTransfer;
use App\Models\LeadReview;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\AssignmentsExpiringSoon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 7: expiry job, expiry warnings, the review queue (reassign / hold / release / pool),
 * deactivation and team removal, and reopening closed leads.
 */
class ReviewQueueTest extends TestCase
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

        $this->org = Organization::factory()->create(['default_country' => 'IN', 'settings' => ['default_assignment_days' => 3, 'expiry_warning_hours' => 24]]);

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
    private function assigned(int $count, User $to, int $days = 3): array
    {
        $leads = $this->asTenant($this->org, fn () => Lead::factory()->count($count)->create()->all());
        $this->actingAs($this->admin)->post(route('assignments.store'), [
            'kind' => 'telecaller', 'source' => 'pool', 'mode' => 'selection',
            'lead_ids' => array_map(fn (Lead $l) => $l->id, $leads), 'recipients' => [$to->id], 'days' => $days,
        ])->assertSessionHasNoErrors();

        return $leads;
    }

    private function fresh(Lead $lead): Lead
    {
        return $this->asTenant($this->org, fn () => Lead::query()->findOrFail($lead->id));
    }

    private function reviewOf(Lead $lead): LeadReview
    {
        return $this->asTenant($this->org, fn () => LeadReview::query()->where('lead_id', $lead->id)->latest('id')->firstOrFail());
    }

    private function expire(): void
    {
        Carbon::setTestNow(now()->addDays(4));
        $this->artisan('crm:process-assignments')->assertSuccessful();
    }

    private function decide(User $actor, array $reviews, string $action, array $extra = [])
    {
        return $this->actingAs($actor)->post(route('reviews.decide'), [
            'review_ids' => array_map(fn (LeadReview $r) => $r->id, $reviews), 'action' => $action, ...$extra,
        ]);
    }

    // ---- expiry -----------------------------------------------------------------------------

    public function test_the_expiry_job_moves_expired_assignments_to_review_once(): void
    {
        [$expiring, $extended] = $this->assigned(2, $this->tc1, 3);
        $this->actingAs($this->managerA)->post(route('leads.assignment.extend', $extended), ['days' => 5, 'reason' => 'Customer abroad']);

        $this->expire();

        $this->asTenant($this->org, function () use ($expiring, $extended) {
            $assignment = LeadAssignment::query()->where('lead_id', $expiring->id)->sole();
            $this->assertSame(AssignmentStatus::ExpiredPendingReview, $assignment->status);
            $this->assertSame(AssignmentEndReason::Expired, $assignment->end_reason);

            $review = LeadReview::query()->where('lead_id', $expiring->id)->sole();
            $this->assertSame(ReviewTrigger::Expired, $review->trigger);
            $this->assertSame(ReviewStatus::Pending, $review->status);
            $this->assertSame((int) $this->teamA->id, (int) $review->team_id);
            $this->assertSame((int) $this->tc1->id, (int) $review->previous_user_id);
            $this->assertSame(LeadAssignmentState::PendingReview, $expiring->fresh()->assignment_state);

            $activity = LeadActivity::query()->where('lead_id', $expiring->id)->where('type', LeadActivityType::AssignmentExpired->value)->sole();
            $this->assertNull($activity->user_id);
            $this->assertSame((int) $this->teamA->id, (int) $activity->team_id);

            $this->assertSame(LeadAssignmentState::Assigned, $extended->fresh()->assignment_state);
        });

        // Running again changes nothing.
        $this->artisan('crm:process-assignments')->assertSuccessful();
        $this->assertSame(1, $this->asTenant($this->org, fn () => LeadReview::query()->count()));

        $this->actingAs($this->managerA)->get(route('leads.show', $expiring))->assertOk();
        $this->actingAs($this->tc1)->get(route('leads.show', $expiring))->assertNotFound();
    }

    public function test_expiry_warnings_are_sent_once_per_assignment(): void
    {
        Notification::fake();
        [$lead] = $this->assigned(2, $this->tc1, 1);

        $this->artisan('crm:process-assignments')->assertSuccessful();
        Notification::assertSentToTimes($this->tc1, AssignmentsExpiringSoon::class, 1);
        Notification::assertSentTo($this->tc1, AssignmentsExpiringSoon::class, fn (AssignmentsExpiringSoon $n) => $n->count === 2 && $n->hours === 24);

        $this->artisan('crm:process-assignments')->assertSuccessful();
        Notification::assertSentToTimes($this->tc1, AssignmentsExpiringSoon::class, 1);

        // Extending clears the flag, so the new expiry is warned about again later.
        $this->actingAs($this->admin)->post(route('leads.assignment.extend', $lead), ['days' => 1, 'reason' => 'More time']);
        Carbon::setTestNow(now()->addHours(30));
        $this->artisan('crm:process-assignments')->assertSuccessful();
        Notification::assertSentToTimes($this->tc1, AssignmentsExpiringSoon::class, 2);
    }

    // ---- review queue ------------------------------------------------------------------------

    public function test_reviewers_see_only_their_queue(): void
    {
        [$a] = $this->assigned(1, $this->tc1);
        [$b] = $this->assigned(1, $this->tc3);
        $this->expire();

        $ids = fn (User $user) => $this->actingAs($user)->get(route('reviews.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('organization/reviews/index'))
            ->inertiaProps('reviews.data');

        $this->assertSame([$a->id], array_column(array_column($ids($this->managerA), 'lead'), 'id'));
        $this->assertSame([$b->id], array_column(array_column($ids($this->managerB), 'lead'), 'id'));
        $this->assertCount(2, $ids($this->admin));
        $this->actingAs($this->tc1)->get(route('reviews.index'))->assertForbidden();

        // Manager B cannot decide Team A's review: skipped, nothing changes.
        $this->decide($this->managerB, [$this->reviewOf($a)], 'pool')->assertSessionHas('warning');
        $this->assertSame(ReviewStatus::Pending, $this->reviewOf($a)->status);
    }

    public function test_reassign_from_review_starts_a_new_assignment_and_moves_followups(): void
    {
        [$lead] = $this->assigned(1, $this->tc1);
        $old = $this->asTenant($this->org, fn () => LeadAssignment::query()->where('lead_id', $lead->id)->sole());
        $followup = $this->asTenant($this->org, fn () => LeadFollowup::factory()->create([
            'lead_id' => $lead->id, 'created_by' => $this->tc1->id, 'assignment_id' => $old->id, 'scheduled_at' => now()->addDays(5),
        ]));
        $this->expire();
        $review = $this->reviewOf($lead);

        // Same telecaller again is allowed: a new row.
        $this->decide($this->managerA, [$review], 'reassign', ['recipients' => [$this->tc1->id], 'days' => 2])->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () use ($lead, $old, $review, $followup) {
            $this->assertSame(AssignmentStatus::ExpiredReviewed, $old->fresh()->status);
            $new = LeadAssignment::query()->findOrFail($lead->fresh()->current_assignment_id);
            $this->assertNotSame($old->id, $new->id);
            $this->assertSame((int) $review->id, (int) $new->review_id);
            $this->assertSame((int) $old->id, (int) $new->previous_assignment_id);
            $this->assertTrue($new->expires_at->equalTo(now()->addDays(2)));
            $this->assertSame(ReviewStatus::Reassigned, $review->fresh()->status);
            $this->assertSame((int) $new->id, (int) $review->fresh()->new_assignment_id);
            $this->assertSame((int) $new->id, (int) $followup->fresh()->assignment_id);
            $this->assertSame((int) $review->id, (int) LeadFollowupTransfer::query()->sole()->review_id);
        });
        $this->actingAs($this->tc1)->get(route('leads.show', $lead))->assertOk();

        // Already decided.
        $this->decide($this->managerA, [$review], 'pool')->assertSessionHas('warning');
    }

    public function test_bulk_reassign_rotates_through_the_team(): void
    {
        $leads = $this->assigned(3, $this->tc1);
        $this->expire();
        $reviews = array_map(fn (Lead $l) => $this->reviewOf($l), $leads);

        $this->decide($this->managerA, $reviews, 'reassign', ['team_id' => $this->teamA->id])->assertSessionHasNoErrors();

        $assignees = array_map(fn (Lead $l) => (int) $this->asTenant($this->org, fn () => LeadAssignment::query()->findOrFail($l->fresh()->current_assignment_id)->assignee_id), $leads);
        $this->assertSame([$this->tc1->id, $this->tc2->id, $this->tc1->id], $assignees);

        // Manager A may not reassign to another team's telecaller.
        [$other] = $this->assigned(1, $this->tc2);
        $this->expire();
        $this->decide($this->managerA, [$this->reviewOf($other)], 'reassign', ['recipients' => [$this->tc3->id]])->assertSessionHasErrors('recipients');
    }

    public function test_hold_release_and_return_to_pool(): void
    {
        [$held, $pooled] = $this->assigned(2, $this->tc1);
        $this->expire();

        $this->decide($this->managerA, [$this->reviewOf($held)], 'hold')->assertSessionHasErrors('reason');
        $this->decide($this->managerA, [$this->reviewOf($held)], 'hold', ['reason' => 'Customer travelling'])->assertSessionHasNoErrors();
        $this->assertSame(LeadAssignmentState::OnHold, $this->fresh($held)->assignment_state);
        $this->assertSame((int) $this->managerA->id, (int) $this->fresh($held)->held_by);
        $this->assertSame(ReviewStatus::OnHold, $this->reviewOf($held)->status);

        $this->decide($this->managerA, [$this->reviewOf($held)], 'release')->assertSessionHasNoErrors();
        $this->assertSame(LeadAssignmentState::PendingReview, $this->fresh($held)->assignment_state);
        $this->assertNull($this->fresh($held)->held_by);

        $this->decide($this->managerA, [$this->reviewOf($pooled)], 'pool')->assertSessionHasNoErrors();
        $fresh = $this->fresh($pooled);
        $this->assertSame(LeadAssignmentState::Available, $fresh->assignment_state);
        $this->assertNull($fresh->current_assignment_id);
        $this->assertSame(AssignmentStatus::ExpiredReviewed, $this->asTenant($this->org, fn () => LeadAssignment::query()->where('lead_id', $pooled->id)->sole()->status));

        // Once in the pool the lead left Team A's queue, but its history keeps it visible to A.
        $this->actingAs($this->managerA)->get(route('leads.show', $pooled))->assertOk();
    }

    // ---- people leaving --------------------------------------------------------------------

    public function test_deactivating_a_telecaller_sends_their_leads_to_review(): void
    {
        $leads = $this->assigned(2, $this->tc1);

        $this->actingAs($this->admin)->post(route('users.deactivate', $this->tc1), ['reason' => 'Left the company'])
            ->assertSessionHas('warning');

        $this->asTenant($this->org, function () use ($leads) {
            foreach ($leads as $lead) {
                $review = LeadReview::query()->where('lead_id', $lead->id)->sole();
                $this->assertSame(ReviewTrigger::UserDeactivated, $review->trigger);
                $this->assertSame((int) $this->teamA->id, (int) $review->team_id);
                $this->assertSame(LeadAssignmentState::PendingReview, $lead->fresh()->assignment_state);
                $this->assertSame(AssignmentEndReason::UserDeactivated, LeadAssignment::query()->where('lead_id', $lead->id)->sole()->end_reason);
            }
        });
    }

    public function test_a_manager_leaving_gives_allocations_back_to_the_pool(): void
    {
        $leads = $this->asTenant($this->org, fn () => Lead::factory()->count(2)->create()->all());
        $this->actingAs($this->admin)->post(route('assignments.store'), [
            'kind' => 'manager_allocation', 'source' => 'pool', 'mode' => 'selection',
            'lead_ids' => array_map(fn (Lead $l) => $l->id, $leads), 'recipients' => [$this->managerA->id],
        ])->assertSessionHasNoErrors();

        $membership = $this->asTenant($this->org, fn () => TeamMember::query()->where('user_id', $this->managerA->id)->whereNull('left_at')->sole());
        $this->actingAs($this->admin)->delete(route('teams.members.destroy', [$this->teamA, $membership]))->assertSessionHas('warning');

        foreach ($leads as $lead) {
            $this->assertSame(LeadAssignmentState::Available, $this->fresh($lead)->assignment_state);
        }
        $this->assertSame(AssignmentEndReason::ManagerRemoved, $this->asTenant($this->org, fn () => LeadAssignment::query()->where('lead_id', $leads[0]->id)->sole()->end_reason));
    }

    public function test_a_telecaller_leaving_a_team_keeps_their_leads_under_that_team(): void
    {
        [$lead] = $this->assigned(1, $this->tc2);
        $membership = $this->asTenant($this->org, fn () => TeamMember::query()->where('user_id', $this->tc2->id)->whereNull('left_at')->sole());

        $this->actingAs($this->admin)->delete(route('teams.members.destroy', [$this->teamA, $membership]))->assertSessionHas('warning');

        $this->assertSame(LeadAssignmentState::Assigned, $this->fresh($lead)->assignment_state);
        $this->actingAs($this->tc2)->get(route('leads.show', $lead))->assertOk();
        $this->actingAs($this->managerA)->get(route('leads.show', $lead))->assertOk();

        // The admin finds them with the "assigned to" filter.
        $this->actingAs($this->admin)->get(route('leads.index', ['assignee' => $this->tc2->id]))
            ->assertInertia(fn (Assert $page) => $page->where('leads.data.0.id', $lead->id)->count('leads.data', 1));
    }

    // ---- reopening -------------------------------------------------------------------------

    public function test_a_closed_lead_is_reopened_on_hold_and_can_be_assigned_again(): void
    {
        [$lead] = $this->assigned(1, $this->tc1);
        $won = $this->asTenant($this->org, fn () => LeadStatus::query()->where('stage', LeadStage::Won->value)->firstOrFail());
        $open = $this->asTenant($this->org, fn () => LeadStatus::query()->where('stage', LeadStage::Open->value)->where('is_default', true)->firstOrFail());
        $this->actingAs($this->tc1)->put(route('leads.update', $lead), ['lead_status_id' => $won->id])->assertSessionHasNoErrors();

        $this->actingAs($this->tc1)->post(route('leads.reopen', $lead), ['lead_status_id' => $open->id, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->managerA)->post(route('leads.reopen', $lead), ['lead_status_id' => $won->id, 'reason' => 'Payment bounced'])
            ->assertSessionHasErrors('lead_status_id');
        $this->actingAs($this->managerA)->post(route('leads.reopen', $lead), ['lead_status_id' => $open->id, 'reason' => 'Payment bounced'])
            ->assertSessionHasNoErrors();

        $fresh = $this->fresh($lead);
        $this->assertNull($fresh->closed_at);
        $this->assertSame((int) $open->id, (int) $fresh->lead_status_id);
        $this->assertSame(LeadAssignmentState::OnHold, $fresh->assignment_state);
        $this->assertSame((int) $this->managerA->id, (int) $fresh->held_by);

        $review = $this->reviewOf($lead);
        $this->assertSame(ReviewTrigger::Reopened, $review->trigger);
        $this->assertSame(ReviewStatus::OnHold, $review->status);
        $this->assertSame((int) $this->teamA->id, (int) $review->team_id);
        $this->assertNull($review->assignment_id);

        $this->decide($this->managerA, [$review], 'reassign', ['recipients' => [$this->tc2->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->tc2)->get(route('leads.show', $lead))->assertOk();
        $this->assertTrue($this->asTenant($this->org, fn () => LeadActivity::query()->where('lead_id', $lead->id)->where('type', LeadActivityType::Reopened->value)->exists()));
    }
}
