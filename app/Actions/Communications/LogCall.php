<?php

namespace App\Actions\Communications;

use App\Actions\Communications\Concerns\LocksLeadForCommunication;
use App\Actions\Followups\CloseFollowup;
use App\Actions\Followups\ScheduleFollowup;
use App\Enums\CallOutcome;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\LeadFollowup;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logs a call made by the actor (§5.12). The caller is always the signed-in user, never a value
 * from the form. In the same transaction it can complete one of the lead's pending follow-ups
 * and schedule the next one. Calls are history: there is no edit or delete.
 */
final class LogCall
{
    use LocksLeadForCommunication;

    public function __construct(
        private readonly LeadActivityRecorder $activity,
        private readonly ScheduleFollowup $schedule,
        private readonly CloseFollowup $close,
    ) {}

    /**
     * @param  array{called_at: CarbonInterface, duration_seconds: int, outcome: CallOutcome, customer_response: ?string, notes: ?string, complete_followup_id: ?int, next_followup_at: ?CarbonInterface, next_followup_notes: ?string}  $data
     */
    public function handle(User $actor, Lead $lead, array $data): LeadCall
    {
        return DB::transaction(function () use ($actor, $lead, $data) {
            $locked = $this->lockForCommunication($actor, $lead);

            $followup = null;
            if ($data['complete_followup_id'] !== null) {
                $followup = LeadFollowup::query()->whereKey($data['complete_followup_id'])->where('lead_id', $locked->id)->lockForUpdate()->first();
                if ($followup === null || $followup->status !== FollowupStatus::Pending) {
                    throw ValidationException::withMessages(['complete_followup_id' => __('That follow-up is no longer pending. Reload the page.')]);
                }
            }

            $call = new LeadCall([
                'lead_id' => $locked->id,
                'assignment_id' => $locked->current_assignment_id,
                'called_at' => $data['called_at'],
                'duration_seconds' => $data['duration_seconds'],
                'outcome' => $data['outcome'],
                'customer_response' => $data['customer_response'],
                'notes' => $data['notes'],
            ]);
            $call->user_id = $actor->id;
            $call->save();

            // Only move last_contacted_at forward: a call logged late must not hide a newer one.
            if ($locked->last_contacted_at === null || $call->called_at->greaterThan($locked->last_contacted_at)) {
                $locked->forceFill(['last_contacted_at' => $call->called_at])->save();
            }

            $this->activity->record($locked, LeadActivityType::CallLogged, $call, array_filter([
                'outcome' => $call->outcome->value,
                'duration' => $call->duration_seconds,
                'called_at' => $call->called_at->toIso8601String(),
            ]), null, $actor->id);

            if ($followup !== null) {
                $this->close->completeLocked($actor, $locked, $followup, $data['notes'], $call);
            }

            if ($data['next_followup_at'] !== null) {
                $this->schedule->onLocked($actor, $locked, $data['next_followup_at'], $data['next_followup_notes'], 'next_followup_at');
            }

            return $call;
        });
    }
}
