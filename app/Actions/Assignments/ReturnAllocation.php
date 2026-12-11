<?php

namespace App\Actions\Assignments;

use App\Actions\Assignments\Concerns\LocksCurrentAssignment;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Models\Lead;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * A manager allocation goes back to the pool: taken back by the admin, or given back by the
 * manager who holds it. Allocations do not expire (OPEN-3).
 */
final class ReturnAllocation
{
    use LocksCurrentAssignment;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Lead $lead, string $reason): void
    {
        DB::transaction(function () use ($actor, $lead, $reason) {
            [$locked, $allocation] = $this->lockCurrent($lead, AssignmentKind::ManagerAllocation);
            if (! $this->authority->canReturnAllocation($actor, $allocation)) {
                throw new AuthorizationException;
            }

            $this->activity->record($locked, LeadActivityType::ReturnedToPool, $allocation, [
                'from' => $allocation->assignee()->value('name'), 'reason' => $reason,
            ], $allocation, $actor->id);

            $this->endAssignment($allocation, AssignmentStatus::Returned, AssignmentEndReason::ReturnedToPool, (int) $actor->id);
            $locked->forceFill(['assignment_state' => LeadAssignmentState::Available, 'current_assignment_id' => null, 'held_by' => null])->save();

            $this->audit->record('allocation.returned', $allocation, [], [
                'lead_id' => $locked->id, 'manager_id' => $allocation->assignee_id, 'reason' => $reason,
            ]);
        });
    }
}
