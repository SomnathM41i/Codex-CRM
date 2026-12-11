<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentBatchMethod;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadAssignmentBatch;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LeadsAssigned;
use App\Queries\LeadListQuery;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentOrder;
use App\Support\Assignments\AssignmentResult;
use App\Support\Assignments\AssignmentSettings;
use App\Support\Assignments\FollowupTransfer;
use App\Support\Audit\AuditLogger;
use App\Support\Leads\LeadFieldAccess;
use App\Support\Notifications\Notify;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assign pool leads to telecallers, allocate pool leads to managers, or distribute a manager's
 * allocated leads to telecallers (§5.5). One action = one batch row.
 *
 * Concurrency (§5.5): leads are processed in chunks, each in its own short transaction. Inside
 * it, the chunk's leads are locked (FOR UPDATE, SKIP LOCKED where supported) and re-checked, so
 * a lead another person is assigning at the same moment is skipped, never assigned twice. The
 * unique "one open assignment per lead" index is the safety net under the locks.
 *
 * Writes are set-based (a few statements per chunk), because shared hosting has no worker to
 * push a large action to.
 */
final class AssignLeads
{
    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentSettings $settings,
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly LeadListQuery $list,
        private readonly LeadFieldAccess $fieldAccess,
        private readonly FollowupTransfer $followups,
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(User $actor, AssignmentOrder $order): AssignmentResult
    {
        $this->authorize($actor, $order);
        $recipients = $this->recipients($actor, $order);
        $days = $order->kind === AssignmentKind::Telecaller ? $this->settings->days($order->days) : null;

        $requested = $order->isSelection()
            ? count(array_unique($order->leadIds ?? []))
            : (int) $order->perRecipient * count($recipients);
        $max = (int) config('crm.assignments.max_leads_per_action');
        if ($requested < 1) {
            throw ValidationException::withMessages(['leads' => __('Choose at least one lead.')]);
        }
        if ($requested > $max) {
            throw ValidationException::withMessages(['leads' => __('One action can hand out at most :max leads.', ['max' => $max])]);
        }

        $batch = new LeadAssignmentBatch([
            'method' => $order->method,
            'duration_days' => $days,
            'lead_count' => 0,
            'filters' => $order->isSelection() ? ['selected' => $requested] : ['per_person' => $order->perRecipient, 'filters' => $order->filters],
            'status' => 'processing',
        ]);
        $batch->created_by = $actor->id;
        $batch->save();

        $counts = array_fill_keys(array_column($recipients, 'id'), 0);
        $assigned = 0;
        $turn = 0;

        try {
            foreach ($this->chunks($actor, $order, $requested) as $candidateIds) {
                $given = DB::transaction(fn () => $this->processChunk($actor, $order, $batch, $candidateIds, $recipients, $turn, $days, $requested - $assigned));
                foreach ($given as $userId) {
                    $counts[$userId]++;
                }
                $assigned += count($given);
                $turn += count($given);
                if ($assigned >= $requested) {
                    break;
                }
            }
        } finally {
            $batch->forceFill(['lead_count' => $assigned, 'status' => 'completed'])->save();
        }

        if ($order->rotationTeamId !== null && $assigned > 0) {
            $last = $recipients[($turn - 1) % count($recipients)]['id'];
            Team::query()->whereKey($order->rotationTeamId)->update(['rr_last_user_id' => $last]);
        }

        if ($assigned > 0) {
            $this->audit->record($order->kind === AssignmentKind::ManagerAllocation ? 'leads.allocated' : 'leads.assigned', $batch, [], [
                'method' => $order->method->value,
                'source' => $order->source,
                'count' => $assigned,
                'requested' => $requested,
                'days' => $days,
                'recipients' => array_filter($counts),
            ]);
        }

        foreach (array_filter($counts) as $userId => $count) {
            if ((int) $userId !== (int) $actor->id) {
                Notify::users((int) $userId, new LeadsAssigned((int) $batch->organization_id, $count, $order->kind->value, $actor->name, $days, (int) $batch->id));
            }
        }

        return new AssignmentResult($batch, $assigned, $requested, $counts);
    }

    /**
     * How many leads a quantity action could take right now, for the assignment page.
     *
     * @param  array<string, mixed>  $filters
     */
    public function countAvailable(User $actor, string $source, array $filters): int
    {
        $order = new AssignmentOrder(AssignmentKind::Telecaller, $source, AssignmentBatchMethod::Quantity, filters: $filters);

        return $this->filtered($actor, $order)->count();
    }

    /**
     * Quantity mode: the lead list filters, narrowed to leads this action may take.
     *
     * @return Builder<Lead>
     */
    private function filtered(User $actor, AssignmentOrder $order): Builder
    {
        $filters = array_diff_key($order->filters, array_flip(['state', 'sort', 'dir', 'page', 'per_page']));
        $fields = $this->fieldAccess->visibleFields($actor)->filter(fn (CustomFieldDefinition $f) => $f->is_filterable)->values();

        return $this->eligible($this->list->build($actor, $filters, $fields), $actor, $order)->reorder();
    }

    private function authorize(User $actor, AssignmentOrder $order): void
    {
        $allowed = match (true) {
            $order->kind === AssignmentKind::ManagerAllocation => $order->source === AssignmentOrder::SOURCE_POOL && $this->authority->managesAll($actor),
            $order->source === AssignmentOrder::SOURCE_POOL => $this->authority->managesAll($actor),
            $order->source === AssignmentOrder::SOURCE_ALLOCATION => $this->authority->managesTeams($actor),
            default => false,
        };

        if (! $allowed) {
            throw new AuthorizationException(__('You cannot hand out these leads.'));
        }
    }

    /**
     * Recipients in rotation order, each checked against what the actor may do.
     *
     * @return list<array{id: int, name: string, team_id: int|null}>
     */
    public function recipients(User $actor, AssignmentOrder $order): array
    {
        if ($order->kind === AssignmentKind::ManagerAllocation) {
            $allowed = $this->authority->managers($actor)->map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name'], 'team_id' => null]);
        } else {
            $allowed = $this->authority->telecallers($actor);
            // Distributing an allocation: only to telecallers of teams the manager manages (decision E).
            if ($order->source === AssignmentOrder::SOURCE_ALLOCATION) {
                $managed = $actor->managedTeamIds();
                $allowed = $allowed->filter(fn (array $t) => in_array($t['team_id'], $managed, true));
            }
            $allowed = $allowed->map(fn (array $t) => ['id' => $t['id'], 'name' => $t['name'], 'team_id' => $t['team_id']]);
        }

        if ($order->rotationTeamId !== null) {
            if ($order->kind !== AssignmentKind::Telecaller) {
                throw ValidationException::withMessages(['team_id' => __('Round-robin works with telecallers only.')]);
            }
            $team = $this->authority->teams($actor)->firstWhere('id', $order->rotationTeamId);
            $members = $allowed->where('team_id', $order->rotationTeamId)->sortKeys()->values()->all();
            if ($team === null || $members === []) {
                throw ValidationException::withMessages(['team_id' => __('This team has no active telecallers you can assign to.')]);
            }

            // Start after the telecaller who received the last lead of this team's rotation.
            $start = 0;
            foreach ($members as $i => $member) {
                if ($member['id'] === (int) $team->rr_last_user_id) {
                    $start = $i + 1;
                }
            }

            return [...array_slice($members, $start % count($members)), ...array_slice($members, 0, $start % count($members))];
        }

        $ids = array_values(array_unique(array_map('intval', $order->recipientIds)));
        if ($ids === []) {
            throw ValidationException::withMessages(['recipients' => __('Choose who receives the leads.')]);
        }

        $recipients = [];
        foreach ($ids as $id) {
            $recipient = $allowed->get($id);
            if ($recipient === null) {
                throw ValidationException::withMessages(['recipients' => __('One of the chosen people cannot receive leads from you.')]);
            }
            $recipients[] = $recipient;
        }

        return $recipients;
    }

    /**
     * Candidate lead ids, chunk by chunk, in id order. Candidates are re-checked under lock.
     *
     * @return \Generator<int, list<int>>
     */
    private function chunks(User $actor, AssignmentOrder $order, int $requested): \Generator
    {
        $size = max(1, (int) config('crm.assignments.chunk_size'));

        if ($order->isSelection()) {
            $ids = $this->eligible($this->visibleLeads->for($actor), $actor, $order)
                ->whereIn('leads.id', array_values(array_unique(array_map('intval', $order->leadIds ?? []))))
                ->orderBy('leads.id')->pluck('leads.id')->map(fn ($id) => (int) $id)->all();

            foreach (array_chunk($ids, $size) as $chunk) {
                yield $chunk;
            }

            return;
        }

        $cursor = 0;

        while (true) {
            // Over-fetch a little: some candidates may be taken by someone else before the lock.
            $ids = $this->filtered($actor, $order)->where('leads.id', '>', $cursor)->orderBy('leads.id')
                ->limit(min($size, $requested) + 20)->pluck('leads.id')->map(fn ($id) => (int) $id)->all();

            if ($ids === []) {
                return;
            }
            $cursor = (int) end($ids);

            yield $ids;
        }
    }

    /**
     * Leads in the state this action may take them from.
     *
     * @template TQuery of Builder<Lead>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    private function eligible(Builder $query, User $actor, AssignmentOrder $order): Builder
    {
        $query->whereNull('leads.closed_at');

        if ($order->source === AssignmentOrder::SOURCE_POOL) {
            return $query->where('leads.assignment_state', LeadAssignmentState::Available->value)->whereNull('leads.current_assignment_id');
        }

        return $query->where('leads.assignment_state', LeadAssignmentState::Allocated->value)
            ->whereIn('leads.current_assignment_id', fn (QueryBuilder $q) => $q->select('id')->from('lead_assignments')
                ->whereColumn('lead_assignments.organization_id', 'leads.organization_id')
                ->where('kind', AssignmentKind::ManagerAllocation->value)
                ->where('assignee_id', $actor->id)
                ->where('status', AssignmentStatus::Active->value));
    }

    /**
     * Locks the chunk, re-checks it and hands the leads out. Runs inside a transaction.
     *
     * @param  list<int>  $candidateIds
     * @param  list<array{id: int, name: string, team_id: int|null}>  $recipients
     * @return list<int> recipient id per lead given out
     */
    private function processChunk(User $actor, AssignmentOrder $order, LeadAssignmentBatch $batch, array $candidateIds, array $recipients, int $turn, ?int $days, int $remaining): array
    {
        $lock = config('crm.assignments.skip_locked') ? 'for update skip locked' : true;
        $leads = $this->eligible(Lead::query(), $actor, $order)
            ->whereIn('leads.id', $candidateIds)->orderBy('leads.id')->limit($remaining)
            ->lock($lock)->get(['leads.id', 'leads.current_assignment_id']);

        if ($leads->isEmpty()) {
            return [];
        }

        $organizationId = (int) $this->tenant->id();
        $now = Carbon::now();
        $leadIds = $leads->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Distribution ends the allocation first: only one open assignment per lead may exist.
        if ($order->source === AssignmentOrder::SOURCE_ALLOCATION) {
            LeadAssignment::query()->whereIn('id', $leads->pluck('current_assignment_id'))->where('status', AssignmentStatus::Active->value)
                ->update(['status' => AssignmentStatus::Distributed->value, 'ended_at' => $now, 'ended_by' => $actor->id,
                    'end_reason' => AssignmentEndReason::Distributed->value, 'updated_at' => $now]);
        }

        $expiresAt = $days === null ? null : $now->copy()->addDays($days);
        $given = [];
        $rows = [];
        foreach ($leads->values() as $i => $lead) {
            $recipient = $recipients[($turn + $i) % count($recipients)];
            $given[] = $recipient['id'];
            $rows[] = [
                'organization_id' => $organizationId,
                'lead_id' => $lead->id,
                'kind' => $order->kind->value,
                'assignee_id' => $recipient['id'],
                'assigned_by' => $actor->id,
                'team_id' => $recipient['team_id'],
                'batch_id' => $batch->id,
                'previous_assignment_id' => $order->source === AssignmentOrder::SOURCE_ALLOCATION ? $lead->current_assignment_id : null,
                'duration_days' => $days,
                'assigned_at' => $now,
                'expires_at' => $expiresAt,
                'original_expires_at' => $expiresAt,
                'extension_count' => 0,
                'status' => AssignmentStatus::Active->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('lead_assignments')->insert($rows);

        /** @var Collection<int, object{id: int, lead_id: int, assignee_id: int, team_id: int|null}> $created */
        $created = DB::table('lead_assignments')->where('organization_id', $organizationId)->where('batch_id', $batch->id)
            ->whereIn('lead_id', $leadIds)->where('status', AssignmentStatus::Active->value)
            ->get(['id', 'lead_id', 'assignee_id', 'team_id']);

        $state = $order->kind === AssignmentKind::ManagerAllocation ? LeadAssignmentState::Allocated : LeadAssignmentState::Assigned;
        DB::table('leads')
            ->join('lead_assignments as la', fn ($join) => $join->on('la.lead_id', '=', 'leads.id')
                ->where('la.batch_id', $batch->id)->where('la.status', AssignmentStatus::Active->value))
            ->where('leads.organization_id', $organizationId)
            ->whereIn('leads.id', $leadIds)
            ->update([
                'leads.current_assignment_id' => DB::raw('la.id'),
                'leads.assignment_state' => $state->value,
                'leads.held_by' => null,
                'leads.updated_at' => $now,
            ]);

        if ($order->kind === AssignmentKind::Telecaller) {
            $this->followups->toAssignments($created->pluck('id')->map(fn ($id) => (int) $id)->all(), (int) $actor->id);
        }

        $this->timeline($actor, $order, $created, $recipients, $expiresAt, $days, $now, $organizationId);

        return $given;
    }

    /**
     * One timeline entry per lead, written in one statement.
     *
     * @param  Collection<int, object{id: int, lead_id: int, assignee_id: int, team_id: int|null}>  $created
     * @param  list<array{id: int, name: string, team_id: int|null}>  $recipients
     */
    private function timeline(User $actor, AssignmentOrder $order, Collection $created, array $recipients, ?Carbon $expiresAt, ?int $days, Carbon $now, int $organizationId): void
    {
        $type = match (true) {
            $order->kind === AssignmentKind::ManagerAllocation => LeadActivityType::Allocated,
            $order->source === AssignmentOrder::SOURCE_ALLOCATION => LeadActivityType::Distributed,
            default => LeadActivityType::Assigned,
        };
        $names = array_column($recipients, 'name', 'id');
        $morph = (new LeadAssignment)->getMorphClass();

        DB::table('lead_activities')->insert($created->map(fn (object $a) => [
            'organization_id' => $organizationId,
            'lead_id' => $a->lead_id,
            'user_id' => $actor->id,
            'assignment_id' => $a->id,
            'team_id' => $a->team_id,
            'type' => $type->value,
            'subject_type' => $morph,
            'subject_id' => $a->id,
            'properties' => json_encode(array_filter([
                'to' => $names[$a->assignee_id] ?? null,
                'days' => $days,
                'expires_at' => $expiresAt?->toIso8601String(),
                'method' => $order->method === AssignmentBatchMethod::Manual ? null : $order->method->value,
            ], fn ($v) => $v !== null)),
            'support_session_id' => $this->tenant->supportSessionId(),
            'created_at' => $now,
        ])->all());
    }
}
