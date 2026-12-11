<?php

namespace App\Actions\Reviews;

use App\Actions\Reviews\Concerns\LocksOpenReview;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentSettings;
use App\Support\Assignments\FollowupTransfer;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Review → new telecaller (§5.6). The expired assignment becomes expired_reviewed, a NEW
 * assignment starts (the same telecaller is allowed), and pending follow-ups move with the
 * lead (§5.7), each transfer pointing at this review.
 */
final class ReassignFromReview
{
    use LocksOpenReview;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentSettings $settings,
        private readonly FollowupTransfer $followups,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, LeadReview $review, int $telecallerId, ?int $days, ?string $reason): LeadAssignment
    {
        $days = $this->settings->days($days);

        return DB::transaction(function () use ($actor, $review, $telecallerId, $days, $reason) {
            [$lead, $locked] = $this->lockReview($this->authority, $actor, $review, [ReviewStatus::Pending, ReviewStatus::OnHold]);

            $recipient = $this->authority->telecallers($actor)->get($telecallerId);
            if ($recipient === null) {
                throw ValidationException::withMessages(['telecaller_id' => __('You cannot assign leads to this person.')]);
            }

            $this->settleEndedAssignment($locked, (int) $actor->id);

            $now = now();
            $new = new LeadAssignment([
                'lead_id' => $lead->id,
                'kind' => AssignmentKind::Telecaller,
                'assignee_id' => $recipient['id'],
                'assigned_by' => $actor->id,
                'team_id' => $recipient['team_id'],
                'previous_assignment_id' => $locked->assignment_id,
                'review_id' => $locked->id,
                'duration_days' => $days,
                'assigned_at' => $now,
                'expires_at' => $now->copy()->addDays($days),
                'original_expires_at' => $now->copy()->addDays($days),
                'extension_count' => 0,
                'status' => AssignmentStatus::Active,
            ]);
            $new->save();

            $this->decide($locked, ReviewStatus::Reassigned, (int) $actor->id, $reason, (int) $new->id);
            $lead->forceFill(['current_assignment_id' => $new->id, 'assignment_state' => LeadAssignmentState::Assigned, 'held_by' => null])->save();
            $moved = $this->followups->toAssignments([(int) $new->id], (int) $actor->id, $reason, (int) $locked->id);

            $this->activity->record($lead, LeadActivityType::Reassigned, $new, array_filter([
                'from' => $locked->previousUser()->value('name'),
                'to' => $recipient['name'],
                'reason' => $reason,
                'days' => $days,
                'expires_at' => $new->expires_at?->toIso8601String(),
                'followups' => $moved ?: null,
                'review' => $locked->trigger->value,
            ], fn ($v) => $v !== null), $new, $actor->id);
            $this->audit->record('review.reassigned', $locked, [], [
                'lead_id' => $lead->id, 'assignee_id' => $recipient['id'], 'days' => $days, 'reason' => $reason, 'followups_moved' => $moved,
            ]);

            return $new;
        });
    }
}
