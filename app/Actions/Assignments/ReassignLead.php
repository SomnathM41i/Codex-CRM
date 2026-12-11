<?php

namespace App\Actions\Assignments;

use App\Actions\Assignments\Concerns\LocksCurrentAssignment;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use App\Notifications\LeadsAssigned;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentSettings;
use App\Support\Assignments\FollowupTransfer;
use App\Support\Audit\AuditLogger;
use App\Support\Notifications\Notify;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Early reassignment (§5.6): the current telecaller assignment ends (revoked, reason
 * "reassigned") and a NEW assignment starts for the chosen telecaller — the same person is
 * allowed and still gets a new row. Pending follow-ups move with the lead (§5.7).
 * The review-queue variant comes with Phase 7.
 */
final class ReassignLead
{
    use LocksCurrentAssignment;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentSettings $settings,
        private readonly FollowupTransfer $followups,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Lead $lead, int $telecallerId, ?int $days, string $reason): LeadAssignment
    {
        $days = $this->settings->days($days);

        return DB::transaction(function () use ($actor, $lead, $telecallerId, $days, $reason) {
            [$locked, $old] = $this->lockCurrent($lead, AssignmentKind::Telecaller);
            if (! $this->authority->canManageAssignment($actor, $old)) {
                throw new AuthorizationException;
            }

            $recipient = $this->authority->telecallers($actor)->get($telecallerId);
            if ($recipient === null) {
                throw ValidationException::withMessages(['telecaller_id' => __('You cannot assign leads to this person.')]);
            }

            $this->endAssignment($old, AssignmentStatus::Revoked, AssignmentEndReason::Reassigned, (int) $actor->id);

            $now = now();
            $new = new LeadAssignment([
                'lead_id' => $locked->id,
                'kind' => AssignmentKind::Telecaller,
                'assignee_id' => $recipient['id'],
                'assigned_by' => $actor->id,
                'team_id' => $recipient['team_id'],
                'previous_assignment_id' => $old->id,
                'duration_days' => $days,
                'assigned_at' => $now,
                'expires_at' => $now->copy()->addDays($days),
                'original_expires_at' => $now->copy()->addDays($days),
                'extension_count' => 0,
                'status' => AssignmentStatus::Active,
            ]);
            $new->save();

            $locked->forceFill(['current_assignment_id' => $new->id, 'assignment_state' => LeadAssignmentState::Assigned, 'held_by' => null])->save();
            $moved = $this->followups->toAssignments([(int) $new->id], (int) $actor->id, $reason);

            $this->activity->record($locked, LeadActivityType::Reassigned, $new, [
                'from' => $old->assignee()->value('name'),
                'to' => $recipient['name'],
                'reason' => $reason,
                'days' => $days,
                'expires_at' => $new->expires_at?->toIso8601String(),
                'followups' => $moved,
            ], $new, $actor->id);
            $this->audit->record('assignment.reassigned', $new, ['assignee_id' => $old->assignee_id, 'assignment_id' => $old->id], [
                'assignee_id' => $new->assignee_id, 'lead_id' => $locked->id, 'reason' => $reason, 'followups_moved' => $moved,
            ]);
            Notify::users((int) $new->assignee_id, new LeadsAssigned((int) $locked->organization_id, 1, AssignmentKind::Telecaller->value, $actor->name, $days));

            return $new;
        });
    }
}
