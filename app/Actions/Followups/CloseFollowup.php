<?php

namespace App\Actions\Followups;

use App\Actions\Communications\Concerns\LocksLeadForCommunication;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\LeadFollowup;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Followups\NextFollowup;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes, cancels or reschedules a pending follow-up (§5.12). Completed and cancelled
 * follow-ups are history and never change again. Rescheduling cancels the old one (reason
 * "rescheduled") and schedules a new one, because a follow-up's time is immutable.
 */
final class CloseFollowup
{
    use LocksLeadForCommunication;

    public const RESCHEDULED = 'rescheduled';

    public function __construct(
        private readonly ScheduleFollowup $schedule,
        private readonly LeadActivityRecorder $activity,
        private readonly NextFollowup $next,
    ) {}

    public function complete(User $actor, LeadFollowup $followup, ?string $notes): void
    {
        DB::transaction(function () use ($actor, $followup, $notes) {
            [$lead, $locked] = $this->lock($actor, $followup);
            $this->completeLocked($actor, $lead, $locked, $notes, null);
        });
    }

    public function cancel(User $actor, LeadFollowup $followup, string $reason): void
    {
        DB::transaction(function () use ($actor, $followup, $reason) {
            [$lead, $locked] = $this->lock($actor, $followup);
            $this->cancelLocked($actor, $lead, $locked, $reason);
            $this->next->refresh($lead);
        });
    }

    public function reschedule(User $actor, LeadFollowup $followup, CarbonInterface $at, ?string $notes): LeadFollowup
    {
        return DB::transaction(function () use ($actor, $followup, $at, $notes) {
            [$lead, $locked] = $this->lock($actor, $followup);
            $this->cancelLocked($actor, $lead, $locked, self::RESCHEDULED);

            // Keep the original notes when no new ones are given.
            return $this->schedule->onLocked($actor, $lead, $at, $notes ?? $locked->notes);
        });
    }

    /**
     * Completion inside a transaction that already holds the lead lock (a logged call).
     */
    public function completeLocked(User $actor, Lead $lead, LeadFollowup $followup, ?string $notes, ?LeadCall $call): void
    {
        $followup->forceFill([
            'status' => FollowupStatus::Completed,
            'completed_at' => now(),
            'completed_by' => $actor->id,
            'completion_notes' => $notes,
            'lead_call_id' => $call?->id,
        ])->save();

        $this->next->refresh($lead);

        $this->activity->record($lead, LeadActivityType::FollowupCompleted, $followup, array_filter([
            'scheduled_at' => $followup->scheduled_at->toIso8601String(),
            'notes' => $notes,
            'call_id' => $call?->id,
        ]), null, $actor->id);
    }

    /**
     * Locks the lead, then the follow-up, and checks it is still pending.
     *
     * @return array{0: Lead, 1: LeadFollowup}
     */
    public function lock(User $actor, LeadFollowup $followup, string $field = 'followup'): array
    {
        $lead = $this->lockForCommunication($actor, Lead::query()->findOrFail($followup->lead_id));

        /** @var LeadFollowup $locked */
        $locked = LeadFollowup::query()->whereKey($followup->id)->where('lead_id', $lead->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== FollowupStatus::Pending) {
            throw ValidationException::withMessages([$field => __('This follow-up is already :status.', ['status' => $locked->status->label()])]);
        }

        return [$lead, $locked];
    }

    private function cancelLocked(User $actor, Lead $lead, LeadFollowup $followup, string $reason): void
    {
        $followup->forceFill([
            'status' => FollowupStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancel_reason' => $reason,
        ])->save();

        $this->activity->record($lead, LeadActivityType::FollowupCancelled, $followup, [
            'scheduled_at' => $followup->scheduled_at->toIso8601String(),
            'reason' => $reason,
        ], null, $actor->id);
    }
}
