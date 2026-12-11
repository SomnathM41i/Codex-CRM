<?php

namespace App\Actions\Reviews;

use App\Actions\Reviews\Concerns\LocksOpenReview;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Put a reviewed lead aside (§5.5): nobody works it, it cannot be assigned, and it stays in
 * the reviewer's "on hold" list until released, reassigned or returned to the pool.
 * Releasing puts it back to pending.
 */
final class HoldReview
{
    use LocksOpenReview;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function hold(User $actor, LeadReview $review, string $reason): void
    {
        DB::transaction(function () use ($actor, $review, $reason) {
            [$lead, $locked] = $this->lockReview($this->authority, $actor, $review, [ReviewStatus::Pending]);

            $this->decide($locked, ReviewStatus::OnHold, (int) $actor->id, $reason);
            $lead->forceFill(['assignment_state' => LeadAssignmentState::OnHold, 'held_by' => $actor->id])->save();

            $this->activity->record($lead, LeadActivityType::PutOnHold, $locked, ['reason' => $reason], null, $actor->id);
            $this->audit->record('review.held', $locked, [], ['lead_id' => $lead->id, 'reason' => $reason]);
        });
    }

    public function release(User $actor, LeadReview $review): void
    {
        DB::transaction(function () use ($actor, $review) {
            [$lead, $locked] = $this->lockReview($this->authority, $actor, $review, [ReviewStatus::OnHold]);

            $locked->forceFill(['status' => ReviewStatus::Pending, 'decided_by' => null, 'decided_at' => null, 'decision_reason' => null])->save();
            $lead->forceFill(['assignment_state' => LeadAssignmentState::PendingReview, 'held_by' => null])->save();

            $this->activity->record($lead, LeadActivityType::HoldReleased, $locked, [], null, $actor->id);
            $this->audit->record('review.released', $locked, [], ['lead_id' => $lead->id]);
        });
    }
}
