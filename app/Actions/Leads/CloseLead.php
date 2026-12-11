<?php

namespace App\Actions\Leads;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentStatus;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\ReviewStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadFollowup;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;

/**
 * Converted / Lost (§5.5, OPEN-8): the open assignment or allocation ends with reason
 * lead_converted / lead_lost, open reviews are closed, pending follow-ups are cancelled with
 * reason "lead_closed", and the lead leaves every work queue. The telecaller loses access
 * immediately; their reports still count the outcome.
 *
 * Must run inside the caller's transaction, with the lead row locked.
 */
final class CloseLead
{
    public const FOLLOWUP_CANCEL_REASON = 'lead_closed';

    public function __construct(private readonly LeadActivityRecorder $activity) {}

    public function handle(Lead $lead, LeadStage $stage, User $actor): void
    {
        $now = now();
        $reason = $stage === LeadStage::Won ? AssignmentEndReason::LeadConverted : AssignmentEndReason::LeadLost;
        $current = $lead->current_assignment_id === null ? null : LeadAssignment::query()->find($lead->current_assignment_id);

        // Timeline first, so the entry is still linked to the assignment it happened under.
        $this->activity->record($lead, LeadActivityType::Closed, null, [
            'outcome' => $stage === LeadStage::Won ? 'converted' : 'lost',
        ], $current, $actor->id);

        LeadAssignment::query()->where('lead_id', $lead->id)->whereIn('status', AssignmentStatus::OPEN)
            ->update(['status' => AssignmentStatus::Closed->value, 'ended_at' => $now, 'ended_by' => $actor->id, 'end_reason' => $reason->value, 'updated_at' => $now]);

        LeadReview::query()->where('lead_id', $lead->id)->whereIn('status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value])
            ->update(['status' => ReviewStatus::Closed->value, 'decided_by' => $actor->id, 'decided_at' => $now, 'decision_reason' => $reason->value, 'updated_at' => $now]);

        LeadFollowup::query()->where('lead_id', $lead->id)->where('status', FollowupStatus::Pending->value)
            ->update(['status' => FollowupStatus::Cancelled->value, 'cancelled_at' => $now, 'cancelled_by' => $actor->id, 'cancel_reason' => self::FOLLOWUP_CANCEL_REASON, 'updated_at' => $now]);

        $lead->forceFill([
            'assignment_state' => LeadAssignmentState::Closed,
            'current_assignment_id' => null,
            'held_by' => null,
            'closed_at' => $now,
            'closed_reason' => $stage === LeadStage::Won ? 'converted' : 'lost',
            'converted_at' => $stage === LeadStage::Won ? $now : null,
            'next_followup_at' => null,
        ])->save();
    }
}
