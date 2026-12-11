<?php

namespace App\Actions\Reviews;

use App\Enums\AssignmentKind;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\LeadStatus;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OPEN-8: a converted or lost lead is reopened by a reviewer. It gets an open status and goes
 * ON HOLD under the person reopening it, through a review with trigger "reopened", so it
 * appears in their review queue and is then reassigned, released or returned to the pool
 * like any other reviewed lead. Its earlier assignments and follow-ups stay as history.
 *
 * Team of the review: a manager reopens into the team that last worked the lead when they
 * manage it, otherwise into their first managed team; a Client Admin into their own queue.
 */
final class ReopenLead
{
    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Lead $lead, int $statusId, string $reason): LeadReview
    {
        return DB::transaction(function () use ($actor, $lead, $statusId, $reason) {
            /** @var Lead $locked */
            $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if ($locked->closed_at === null) {
                throw ValidationException::withMessages(['lead_status_id' => __('This lead is not closed.')]);
            }
            if (! $this->authority->canReopen($actor, $locked)) {
                throw new AuthorizationException;
            }

            $status = LeadStatus::query()->whereKey($statusId)->where('is_active', true)->where('stage', LeadStage::Open->value)->first();
            if ($status === null) {
                throw ValidationException::withMessages(['lead_status_id' => __('Choose an active open status.')]);
            }

            $last = LeadAssignment::query()->where('lead_id', $locked->id)->where('kind', AssignmentKind::Telecaller->value)
                ->latest('assigned_at')->latest('id')->first();

            $teamId = null;
            if (! $this->authority->reviewsAll($actor)) {
                $managed = $actor->managedTeamIds();
                $teamId = $last !== null && in_array((int) $last->team_id, $managed, true) ? (int) $last->team_id : ($managed[0] ?? null);
                if ($teamId === null) {
                    throw new AuthorizationException;
                }
            }

            $review = new LeadReview([
                'lead_id' => $locked->id,
                'assignment_id' => null,
                'trigger' => ReviewTrigger::Reopened,
                'team_id' => $teamId,
                'previous_user_id' => $last?->assignee_id,
                'status' => ReviewStatus::OnHold,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ]);
            $review->save();

            $old = ['status_id' => $locked->lead_status_id, 'closed_reason' => $locked->closed_reason, 'closed_at' => $locked->closed_at->toIso8601String()];
            $oldStatus = LeadStatus::query()->whereKey($locked->lead_status_id)->value('name');

            $locked->forceFill([
                'lead_status_id' => $status->id,
                'closed_at' => null,
                'closed_reason' => null,
                'converted_at' => null,
                'assignment_state' => LeadAssignmentState::OnHold,
                'current_assignment_id' => null,
                'held_by' => $actor->id,
            ])->save();

            $this->activity->record($locked, LeadActivityType::Reopened, $review, [
                'reason' => $reason, 'old' => $oldStatus, 'new' => $status->name,
            ], null, $actor->id);
            $this->audit->record('lead.reopened', $locked, $old, ['status_id' => $status->id, 'reason' => $reason, 'review_id' => $review->id]);

            return $review;
        });
    }
}
