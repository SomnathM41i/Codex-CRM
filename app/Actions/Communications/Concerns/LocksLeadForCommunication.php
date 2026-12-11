<?php

namespace App\Actions\Communications\Concerns;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Locks the lead and checks again, under the lock, that the actor may still log communication
 * on it. Revoking or expiring an assignment locks the same row, so a telecaller whose lead was
 * just taken away cannot write to it a moment later.
 */
trait LocksLeadForCommunication
{
    private function lockForCommunication(User $actor, Lead $lead): Lead
    {
        /** @var Lead $locked */
        $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

        if (Gate::forUser($actor)->denies('logCommunication', $locked)) {
            throw new AuthorizationException(__('You can no longer log activity on this lead.'));
        }

        return $locked;
    }

    /** The lead's active telecaller assignment, if it has one. */
    private function activeTelecallerAssignment(Lead $lead): ?LeadAssignment
    {
        if ($lead->current_assignment_id === null) {
            return null;
        }

        $assignment = LeadAssignment::query()->find($lead->current_assignment_id);

        return $assignment !== null && $assignment->kind === AssignmentKind::Telecaller && $assignment->status === AssignmentStatus::Active
            ? $assignment : null;
    }
}
