<?php

namespace App\Actions\Assignments\Concerns;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Validation\ValidationException;

/**
 * Locks the lead and its current open assignment of the given kind, re-reading both, so two
 * people acting on the same lead at the same moment are serialized and the second one sees
 * the first one's result.
 */
trait LocksCurrentAssignment
{
    /**
     * @return array{0: Lead, 1: LeadAssignment}
     */
    private function lockCurrent(Lead $lead, AssignmentKind $kind): array
    {
        /** @var Lead $locked */
        $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

        $assignment = $locked->current_assignment_id === null ? null
            : LeadAssignment::query()->whereKey($locked->current_assignment_id)->lockForUpdate()->first();

        if ($assignment === null || $assignment->kind !== $kind || $assignment->status !== AssignmentStatus::Active || $locked->closed_at !== null) {
            throw ValidationException::withMessages(['lead' => $kind === AssignmentKind::Telecaller
                ? __('This lead no longer has an active telecaller assignment. Reload the page.')
                : __('This lead is no longer allocated to a manager. Reload the page.')]);
        }

        return [$locked, $assignment];
    }

    private function endAssignment(LeadAssignment $assignment, AssignmentStatus $status, AssignmentEndReason $reason, int $actorId): void
    {
        $assignment->forceFill([
            'status' => $status,
            'ended_at' => now(),
            'ended_by' => $actorId,
            'end_reason' => $reason,
        ])->save();
    }
}
