<?php

namespace App\Actions\Followups;

use App\Actions\Communications\Concerns\LocksLeadForCommunication;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Followups\NextFollowup;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schedules a follow-up (§5.12). It belongs to whoever works the lead now: the telecaller with
 * the active assignment, otherwise the person scheduling it. When the lead is reassigned it
 * moves with the lead (FollowupTransfer). The time and the notes never change afterwards;
 * rescheduling cancels it and schedules a new one. No automatic status change (OPEN-9).
 */
final class ScheduleFollowup
{
    use LocksLeadForCommunication;

    public function __construct(
        private readonly LeadActivityRecorder $activity,
        private readonly NextFollowup $next,
    ) {}

    public function handle(User $actor, Lead $lead, CarbonInterface $at, ?string $notes): LeadFollowup
    {
        return DB::transaction(function () use ($actor, $lead, $at, $notes) {
            $locked = $this->lockForCommunication($actor, $lead);

            return $this->onLocked($actor, $locked, $at, $notes);
        });
    }

    /**
     * For callers that already hold the lead lock (logging a call, rescheduling).
     */
    public function onLocked(User $actor, Lead $locked, CarbonInterface $at, ?string $notes, string $field = 'scheduled_at'): LeadFollowup
    {
        if ($locked->closed_at !== null) {
            throw ValidationException::withMessages([$field => __('This lead is closed. Reopen it before scheduling a follow-up.')]);
        }
        if (! $at->isFuture()) {
            throw ValidationException::withMessages([$field => __('Choose a time in the future.')]);
        }

        $assignment = $this->activeTelecallerAssignment($locked);

        $followup = new LeadFollowup([
            'lead_id' => $locked->id,
            'origin_assignment_id' => $locked->current_assignment_id,
            'assignment_id' => $assignment?->id,
            'created_by' => $actor->id,
            'assigned_to' => $assignment !== null ? $assignment->assignee_id : $actor->id,
            'scheduled_at' => $at,
            'notes' => $notes,
            'status' => FollowupStatus::Pending,
        ]);
        $followup->save();

        $this->next->refresh($locked);

        $this->activity->record($locked, LeadActivityType::FollowupScheduled, $followup, array_filter([
            'scheduled_at' => $followup->scheduled_at->toIso8601String(),
            'notes' => $notes,
        ]), $assignment, $actor->id);

        return $followup;
    }
}
