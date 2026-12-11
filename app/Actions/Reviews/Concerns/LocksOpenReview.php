<?php

namespace App\Actions\Reviews\Concerns;

use App\Enums\AssignmentStatus;
use App\Enums\ReviewStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\User;
use App\Support\Assignments\AssignmentAuthority;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Locks the lead, then the review (same order as every other lead action, so two reviewers
 * deciding the same lead are serialized), and re-checks that the review is still open in one
 * of the expected statuses and that this user may decide it.
 */
trait LocksOpenReview
{
    /**
     * @param  list<ReviewStatus>  $statuses
     * @return array{0: Lead, 1: LeadReview}
     */
    private function lockReview(AssignmentAuthority $authority, User $actor, LeadReview $review, array $statuses): array
    {
        /** @var Lead $lead */
        $lead = Lead::query()->whereKey($review->lead_id)->lockForUpdate()->firstOrFail();
        /** @var LeadReview $locked */
        $locked = LeadReview::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();

        if (! in_array($locked->status, $statuses, true)) {
            throw ValidationException::withMessages(['review' => __('This review has already been decided. Reload the page.')]);
        }
        if (! $authority->canReview($actor, $locked)) {
            throw new AuthorizationException;
        }

        return [$lead, $locked];
    }

    /**
     * The assignment that expired stops being "open" once a reviewer decides (§5.3).
     * Revoked assignments are already final and stay as they are.
     */
    private function settleEndedAssignment(LeadReview $review, int $actorId): void
    {
        if ($review->assignment_id === null) {
            return;
        }

        LeadAssignment::query()->whereKey($review->assignment_id)
            ->where('status', AssignmentStatus::ExpiredPendingReview->value)
            ->update(['status' => AssignmentStatus::ExpiredReviewed->value, 'ended_by' => $actorId, 'updated_at' => now()]);
    }

    private function decide(LeadReview $review, ReviewStatus $status, int $actorId, ?string $reason, ?int $newAssignmentId = null): void
    {
        $review->forceFill([
            'status' => $status,
            'decided_by' => $actorId,
            'decided_at' => now(),
            'decision_reason' => $reason,
            'new_assignment_id' => $newAssignmentId,
        ])->save();
    }
}
