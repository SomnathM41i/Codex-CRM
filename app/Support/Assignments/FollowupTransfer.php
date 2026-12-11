<?php

namespace App\Support\Assignments;

use App\Enums\FollowupStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * §5.7: when a lead gets a new telecaller assignment, its pending follow-ups (overdue ones
 * included) move to the new telecaller. Each move is recorded in lead_followup_transfers;
 * scheduled_at, notes, created_by and origin_assignment_id never change. Completed and
 * cancelled follow-ups are never touched.
 *
 * Set-based, so a batch of 500 leads costs two statements. Call inside the caller's transaction.
 */
final class FollowupTransfer
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  list<int>  $assignmentIds  the NEW telecaller assignments
     * @return int follow-ups moved
     */
    public function toAssignments(array $assignmentIds, int $actorId, ?string $reason = null, ?int $reviewId = null): int
    {
        if ($assignmentIds === []) {
            return 0;
        }

        $organizationId = $this->tenant->id() ?? throw new \LogicException('Follow-up transfer needs a tenant.');
        $now = now();
        $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));

        // A follow-up already pointing at its new assignment (same telecaller, same row) is skipped.
        $where = "a.id IN ({$placeholders}) AND a.organization_id = ? AND f.organization_id = ? AND f.status = ?
            AND (f.assignment_id IS NULL OR f.assignment_id <> a.id)";
        $bindings = [...$assignmentIds, $organizationId, $organizationId, FollowupStatus::Pending->value];

        DB::insert(
            "INSERT INTO lead_followup_transfers
                (organization_id, followup_id, lead_id, from_user_id, to_user_id, from_assignment_id, to_assignment_id,
                 review_id, transferred_by, transferred_at, reason)
             SELECT f.organization_id, f.id, f.lead_id, f.assigned_to, a.assignee_id, f.assignment_id, a.id, ?, ?, ?, ?
             FROM lead_followups f JOIN lead_assignments a ON a.lead_id = f.lead_id
             WHERE {$where}",
            [$reviewId, $actorId, $now, $reason, ...$bindings],
        );

        return DB::update(
            "UPDATE lead_followups f JOIN lead_assignments a ON a.lead_id = f.lead_id
             SET f.assigned_to = a.assignee_id, f.assignment_id = a.id, f.updated_at = ?
             WHERE {$where}",
            [$now, ...$bindings],
        );
    }
}
