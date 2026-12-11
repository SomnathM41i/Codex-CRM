<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\LeadAssignment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bookkeeping after expiry (§5.5 "Expire"). Access has already ended at the exact second,
 * because it is checked against the clock (§5.4); this moves expired telecaller assignments
 * to expired_pending_review, the lead to pending_review, and opens a review for the
 * assignment's team (no team → the Client Admin queue).
 *
 * Idempotent and safe to run late or twice: it only touches rows still 'active' and past
 * expiry, re-checked under lock. Locks the leads first, like every per-lead action.
 * Runs in the current tenant context; the command loops over organizations.
 */
final class ExpireAssignments
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Expires up to $limit assignments in one transaction.
     *
     * @return int assignments expired
     */
    public function chunk(int $limit, ?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        $organizationId = $this->tenant->id() ?? throw new \LogicException('Expiry needs a tenant.');
        $lock = config('crm.assignments.skip_locked') ? 'for update skip locked' : true;

        return DB::transaction(function () use ($limit, $now, $organizationId, $lock) {
            $leads = DB::table('leads')
                ->join('lead_assignments as a', 'a.id', '=', 'leads.current_assignment_id')
                ->where('leads.organization_id', $organizationId)
                ->where('a.organization_id', $organizationId)
                ->where('a.kind', AssignmentKind::Telecaller->value)
                ->where('a.status', AssignmentStatus::Active->value)
                ->where('a.expires_at', '<=', $now)
                ->orderBy('a.expires_at')
                ->limit($limit)
                ->lock($lock)
                ->get(['leads.id as lead_id', 'a.id as assignment_id', 'a.assignee_id', 'a.team_id']);

            if ($leads->isEmpty()) {
                return 0;
            }

            $assignmentIds = $leads->pluck('assignment_id')->map(fn ($id) => (int) $id)->all();

            // Re-checked in the WHERE: an extension or revoke that won the race is left alone.
            $expired = LeadAssignment::query()->whereIn('id', $assignmentIds)
                ->where('status', AssignmentStatus::Active->value)->where('expires_at', '<=', $now)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($expired === []) {
                return 0;
            }
            $rows = $leads->whereIn('assignment_id', $expired);

            LeadAssignment::query()->whereIn('id', $expired)->update([
                'status' => AssignmentStatus::ExpiredPendingReview->value,
                'ended_at' => $now,
                'end_reason' => AssignmentEndReason::Expired->value,
                'updated_at' => $now,
            ]);

            DB::table('lead_reviews')->insert($rows->map(fn (object $r) => [
                'organization_id' => $organizationId,
                'lead_id' => $r->lead_id,
                'assignment_id' => $r->assignment_id,
                'trigger' => ReviewTrigger::Expired->value,
                'team_id' => $r->team_id,
                'previous_user_id' => $r->assignee_id,
                'status' => ReviewStatus::Pending->value,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all());

            DB::table('leads')->where('organization_id', $organizationId)
                ->whereIn('id', $rows->pluck('lead_id')->all())
                ->update(['assignment_state' => LeadAssignmentState::PendingReview->value, 'updated_at' => $now]);

            $morph = (new LeadAssignment)->getMorphClass();
            DB::table('lead_activities')->insert($rows->map(fn (object $r) => [
                'organization_id' => $organizationId,
                'lead_id' => $r->lead_id,
                'user_id' => null, // system
                'assignment_id' => $r->assignment_id,
                'team_id' => $r->team_id,
                'type' => LeadActivityType::AssignmentExpired->value,
                'subject_type' => $morph,
                'subject_id' => $r->assignment_id,
                'properties' => null,
                'support_session_id' => null,
                'created_at' => $now,
            ])->values()->all());

            return count($expired);
        }, attempts: 3); // a deadlock with a user action is retried
    }
}
