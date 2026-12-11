<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;

/**
 * When a person stops being able to work their leads (decision H, OPEN-3):
 *  - deactivated telecaller: each active assignment is revoked (user_deactivated) and goes to
 *    the review queue of the assignment's team;
 *  - deactivated manager, or a manager who no longer manages any team: their open allocations
 *    go back to the pool.
 * History (calls, notes, follow-ups, activities) keeps them as its author.
 * Runs inside the caller's transaction; locks each lead like every other lead action.
 */
final class EndUserAssignments
{
    public function __construct(private readonly LeadActivityRecorder $activity) {}

    /**
     * @return array{reviews: int, returned: int}
     */
    public function forDeactivatedUser(User $actor, User $user, string $reason): array
    {
        return [
            'reviews' => $this->revokeTelecallerAssignments($actor, $user, $reason),
            'returned' => $this->returnAllocations($actor, $user, AssignmentEndReason::UserDeactivated, $reason),
        ];
    }

    public function returnAllocations(User $actor, User $manager, AssignmentEndReason $endReason, string $reason): int
    {
        $count = 0;
        foreach ($this->openOf($manager, AssignmentKind::ManagerAllocation) as $leadId) {
            [$lead, $allocation] = $this->lock($leadId, $manager, AssignmentKind::ManagerAllocation);
            if ($allocation === null) {
                continue;
            }

            $this->activity->record($lead, LeadActivityType::ReturnedToPool, $allocation, [
                'from' => $manager->name, 'reason' => $reason,
            ], $allocation, $actor->id);
            $allocation->forceFill(['status' => AssignmentStatus::Returned, 'ended_at' => now(), 'ended_by' => $actor->id, 'end_reason' => $endReason])->save();
            $lead->forceFill(['assignment_state' => LeadAssignmentState::Available, 'current_assignment_id' => null, 'held_by' => null])->save();
            $count++;
        }

        return $count;
    }

    private function revokeTelecallerAssignments(User $actor, User $user, string $reason): int
    {
        $count = 0;
        foreach ($this->openOf($user, AssignmentKind::Telecaller) as $leadId) {
            [$lead, $assignment] = $this->lock($leadId, $user, AssignmentKind::Telecaller);
            if ($assignment === null) {
                continue;
            }

            $this->activity->record($lead, LeadActivityType::AssignmentRevoked, $assignment, [
                'from' => $user->name, 'reason' => $reason, 'destination' => 'review', 'deactivated' => true,
            ], $assignment, $actor->id);
            $assignment->forceFill(['status' => AssignmentStatus::Revoked, 'ended_at' => now(), 'ended_by' => $actor->id, 'end_reason' => AssignmentEndReason::UserDeactivated])->save();

            (new LeadReview([
                'lead_id' => $lead->id,
                'assignment_id' => $assignment->id,
                'trigger' => ReviewTrigger::UserDeactivated,
                'team_id' => $assignment->team_id,
                'previous_user_id' => $user->id,
                'status' => ReviewStatus::Pending,
            ]))->save();
            $lead->forceFill(['assignment_state' => LeadAssignmentState::PendingReview, 'held_by' => null])->save();
            $count++;
        }

        return $count;
    }

    /**
     * Leads whose CURRENT assignment is an active one of this kind held by the user.
     *
     * @return list<int>
     */
    private function openOf(User $user, AssignmentKind $kind): array
    {
        return LeadAssignment::query()->where('assignee_id', $user->id)->where('kind', $kind->value)
            ->where('status', AssignmentStatus::Active->value)->orderBy('lead_id')
            ->pluck('lead_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array{0: Lead, 1: LeadAssignment|null}
     */
    private function lock(int $leadId, User $user, AssignmentKind $kind): array
    {
        /** @var Lead $lead */
        $lead = Lead::query()->whereKey($leadId)->lockForUpdate()->firstOrFail();
        $assignment = $lead->current_assignment_id === null ? null : LeadAssignment::query()
            ->whereKey($lead->current_assignment_id)->where('assignee_id', $user->id)->where('kind', $kind->value)
            ->where('status', AssignmentStatus::Active->value)->lockForUpdate()->first();

        return [$lead, $assignment];
    }
}
