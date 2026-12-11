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
 * Review → organization pool (§5.5). Pending follow-ups stay parked with the lead and move
 * to whoever gets it next.
 */
final class ReturnReviewToPool
{
    use LocksOpenReview;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, LeadReview $review, ?string $reason): void
    {
        DB::transaction(function () use ($actor, $review, $reason) {
            [$lead, $locked] = $this->lockReview($this->authority, $actor, $review, [ReviewStatus::Pending, ReviewStatus::OnHold]);

            $this->settleEndedAssignment($locked, (int) $actor->id);
            $this->decide($locked, ReviewStatus::ReturnedToPool, (int) $actor->id, $reason);

            // Timeline before the pointer is cleared, so the entry keeps the team snapshot.
            $this->activity->record($lead, LeadActivityType::ReturnedToPool, $locked, array_filter(['reason' => $reason]), null, $actor->id);
            $lead->forceFill(['assignment_state' => LeadAssignmentState::Available, 'current_assignment_id' => null, 'held_by' => null])->save();

            $this->audit->record('review.returned_to_pool', $locked, [], ['lead_id' => $lead->id, 'reason' => $reason]);
        });
    }
}
