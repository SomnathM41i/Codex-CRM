<?php

namespace App\Actions\Assignments;

use App\Actions\Assignments\Concerns\LocksCurrentAssignment;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\Lead;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Takes a lead away from its telecaller before expiry (§5.5, OPEN-7). The telecaller loses
 * access at once. Where the lead goes:
 *  - review (default): a pending review for the assignment's team, like an expiry;
 *  - hold: the review is created already on hold, held by the person revoking;
 *  - pool: straight back to the organization pool.
 * Pending follow-ups stay parked until the next assignment (§5.7).
 */
final class RevokeAssignment
{
    use LocksCurrentAssignment;

    public const DESTINATIONS = ['review', 'hold', 'pool'];

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Lead $lead, string $reason, string $destination = 'review'): void
    {
        if (! in_array($destination, self::DESTINATIONS, true)) {
            throw new \InvalidArgumentException("Unknown destination {$destination}.");
        }

        DB::transaction(function () use ($actor, $lead, $reason, $destination) {
            [$locked, $assignment] = $this->lockCurrent($lead, AssignmentKind::Telecaller);
            if (! $this->authority->canManageAssignment($actor, $assignment)) {
                throw new AuthorizationException;
            }

            // Timeline first, so the entry is still linked to the assignment it ends.
            $this->activity->record($locked, LeadActivityType::AssignmentRevoked, $assignment, [
                'from' => $assignment->assignee()->value('name'), 'reason' => $reason, 'destination' => $destination,
            ], $assignment, $actor->id);

            $this->endAssignment($assignment, AssignmentStatus::Revoked, AssignmentEndReason::Revoked, (int) $actor->id);

            if ($destination === 'pool') {
                $locked->forceFill(['assignment_state' => LeadAssignmentState::Available, 'current_assignment_id' => null, 'held_by' => null])->save();
            } else {
                $hold = $destination === 'hold';
                $review = new LeadReview([
                    'lead_id' => $locked->id,
                    'assignment_id' => $assignment->id,
                    'trigger' => ReviewTrigger::Revoked,
                    'team_id' => $assignment->team_id,
                    'previous_user_id' => $assignment->assignee_id,
                    'status' => $hold ? ReviewStatus::OnHold : ReviewStatus::Pending,
                    'decided_by' => $hold ? $actor->id : null,
                    'decided_at' => $hold ? now() : null,
                    'decision_reason' => $hold ? $reason : null,
                ]);
                $review->save();

                // The pointer stays on the ended assignment: the review and the team snapshot hang off it.
                $locked->forceFill([
                    'assignment_state' => $hold ? LeadAssignmentState::OnHold : LeadAssignmentState::PendingReview,
                    'held_by' => $hold ? $actor->id : null,
                ])->save();
            }

            $this->audit->record('assignment.revoked', $assignment, [], [
                'lead_id' => $locked->id, 'assignee_id' => $assignment->assignee_id, 'reason' => $reason, 'destination' => $destination,
            ]);
        });
    }
}
