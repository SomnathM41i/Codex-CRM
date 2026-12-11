<?php

namespace App\Queries\Reports;

use App\Enums\AssignmentKind;
use App\Enums\CallOutcome;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\ReportScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Work done per person in a period (§5.13). Only aggregates; no lead data leaves this class.
 *
 * Every query filters organization_id explicitly (these are plain query-builder queries, which
 * the tenant scope does not touch). Team scoping uses the team recorded on the assignment the
 * work happened under, so a manager sees what was done for their teams, not everything their
 * members did elsewhere (same rule as the lead history, OPEN-6).
 *
 *  - assigned:   telecaller assignments that started in the period;
 *  - calls / connected / talk_seconds: calls logged in the period, by caller;
 *  - followups_done: follow-ups completed in the period, by who completed them;
 *  - overdue:    follow-ups pending and past their time right now, by current owner;
 *  - converted / lost: leads closed in the period, credited to the telecaller whose assignment
 *    was current at the time, otherwise to the person who closed the lead.
 */
final class PerformanceReport
{
    public const METRICS = ['assigned', 'calls', 'connected', 'talk_seconds', 'followups_done', 'overdue', 'converted', 'lost'];

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function run(ReportScope $scope, ReportPeriod $period, bool $includeIdle = true): array
    {
        $empty = array_fill_keys(self::METRICS, 0);

        if ($scope->isEmpty()) {
            return ['rows' => [], 'totals' => $empty];
        }

        /** @var array<int, array<string, int>> $byUser */
        $byUser = [];
        $add = function (iterable $results, array $columns) use (&$byUser, $empty): void {
            foreach ($results as $result) {
                $id = (int) $result->user_id;
                if ($id === 0) {
                    continue;
                }
                $byUser[$id] ??= $empty;
                foreach ($columns as $column) {
                    $byUser[$id][$column] += (int) $result->{$column};
                }
            }
        };

        $add($this->assigned($scope, $period), ['assigned']);
        $add($this->calls($scope, $period), ['calls', 'connected', 'talk_seconds']);
        $add($this->followupsDone($scope, $period), ['followups_done']);
        $add($this->overdue($scope), ['overdue']);
        $add($this->closed($scope, $period), ['converted', 'lost']);

        if ($includeIdle) {
            foreach ($this->idleTelecallers($scope) as $id) {
                $byUser[$id] ??= $empty;
            }
        }

        $users = User::query()->where('organization_id', $scope->organizationId)
            ->whereIn('id', array_keys($byUser))->get(['id', 'name', 'status'])->keyBy('id');

        $rows = [];
        foreach ($byUser as $id => $metrics) {
            $user = $users->get($id);
            if ($user === null) {
                continue; // never another organization's user
            }
            $rows[] = ['user_id' => $id, 'name' => $user->name, 'active' => $user->isActive(), ...$metrics];
        }

        usort($rows, fn (array $a, array $b) => [$b['converted'], $b['calls'], $a['name']] <=> [$a['converted'], $a['calls'], $b['name']]);

        $totals = $empty;
        foreach ($rows as $row) {
            foreach (self::METRICS as $metric) {
                $totals[$metric] += $row[$metric];
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** @return iterable<object> */
    private function assigned(ReportScope $scope, ReportPeriod $period): iterable
    {
        // Index hints (Phase 11 load test): left alone, MySQL prefers an index that avoids a temporary
        // table for GROUP BY and scans all history; the hinted index reads only the period.
        $q = DB::table('lead_assignments as a')->useIndex('lead_assignments_org_kind_assigned_index')
            ->selectRaw('a.assignee_id as user_id, count(*) as assigned')
            ->where('a.organization_id', $scope->organizationId)
            ->where('a.kind', AssignmentKind::Telecaller->value)
            ->where('a.assigned_at', '>=', $period->start)->where('a.assigned_at', '<', $period->end);

        return $this->limit($q, $scope, 'a.team_id', 'a.assignee_id')->groupBy('a.assignee_id')->get();
    }

    /** @return iterable<object> */
    private function calls(ReportScope $scope, ReportPeriod $period): iterable
    {
        $connected = implode(',', array_map(fn (string $o) => DB::getPdo()->quote($o), CallOutcome::CONNECTED));

        $q = DB::table('lead_calls as c')
            ->selectRaw("c.user_id as user_id, count(*) as calls, sum(case when c.outcome in ({$connected}) then 1 else 0 end) as connected, coalesce(sum(c.duration_seconds), 0) as talk_seconds")
            ->where('c.organization_id', $scope->organizationId)
            ->where('c.called_at', '>=', $period->start)->where('c.called_at', '<', $period->end);

        return $this->limit($q, $scope, 'a.team_id', 'c.user_id', 'c.assignment_id')->groupBy('c.user_id')->get();
    }

    /** @return iterable<object> */
    private function followupsDone(ReportScope $scope, ReportPeriod $period): iterable
    {
        $q = DB::table('lead_followups as f')->useIndex('lead_followups_org_status_completed_index')
            ->selectRaw('f.completed_by as user_id, count(*) as followups_done')
            ->where('f.organization_id', $scope->organizationId)
            ->where('f.status', FollowupStatus::Completed->value)
            ->where('f.completed_at', '>=', $period->start)->where('f.completed_at', '<', $period->end);

        return $this->limit($q, $scope, 'a.team_id', 'f.completed_by', 'f.assignment_id')->groupBy('f.completed_by')->get();
    }

    /** @return iterable<object> */
    private function overdue(ReportScope $scope): iterable
    {
        $q = DB::table('lead_followups as f')->useIndex('lead_followups_org_status_scheduled_to_index')
            ->selectRaw('f.assigned_to as user_id, count(*) as overdue')
            ->where('f.organization_id', $scope->organizationId)
            ->where('f.status', FollowupStatus::Pending->value)
            ->where('f.scheduled_at', '<', now());

        return $this->limit($q, $scope, 'a.team_id', 'f.assigned_to', 'f.assignment_id')->groupBy('f.assigned_to')->get();
    }

    /** @return iterable<object> */
    private function closed(ReportScope $scope, ReportPeriod $period): iterable
    {
        $credited = "case when a.kind = '".AssignmentKind::Telecaller->value."' then a.assignee_id else act.user_id end";
        $outcome = "json_unquote(json_extract(act.properties, '$.outcome'))";

        $q = DB::table('lead_activities as act')
            ->leftJoin('lead_assignments as a', 'a.id', '=', 'act.assignment_id')
            ->selectRaw("{$credited} as user_id, count(distinct case when {$outcome} = 'converted' then act.lead_id end) as converted, count(distinct case when {$outcome} = 'lost' then act.lead_id end) as lost")
            ->where('act.organization_id', $scope->organizationId)
            ->where('act.type', LeadActivityType::Closed->value)
            ->where('act.created_at', '>=', $period->start)->where('act.created_at', '<', $period->end);

        if ($scope->userId !== null) {
            $q->whereRaw("{$credited} = ?", [$scope->userId]);
        }
        if ($scope->teamIds !== null) {
            $q->whereIn('act.team_id', $scope->teamIds);
        }

        return $q->groupByRaw($credited)->get();
    }

    /**
     * Active telecallers of the teams in scope, so people with no work in the period show as 0.
     *
     * @return list<int>
     */
    private function idleTelecallers(ReportScope $scope): array
    {
        if (! $scope->coversOthers()) {
            return $scope->userId === null ? [] : [$scope->userId];
        }

        $q = DB::table('team_members as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $scope->organizationId)
            ->where('u.organization_id', $scope->organizationId)
            ->where('m.member_role', TeamMemberRole::Telecaller->value)
            ->whereNull('m.left_at')
            ->where('u.status', UserStatus::Active->value);

        if ($scope->teamIds !== null) {
            $q->whereIn('m.team_id', $scope->teamIds);
        }

        return $q->distinct()->pluck('m.user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  string|null  $viaAssignment  column holding the assignment id, when the team is only
     *                                      known through the assignment (joined only for team scope)
     */
    private function limit(Builder $q, ReportScope $scope, string $teamColumn, string $userColumn, ?string $viaAssignment = null): Builder
    {
        if ($scope->userId !== null) {
            $q->where($userColumn, $scope->userId);
        }
        if ($scope->teamIds !== null) {
            if ($viaAssignment !== null) {
                $q->leftJoin('lead_assignments as a', 'a.id', '=', $viaAssignment);
            }
            $q->whereIn($teamColumn, $scope->teamIds);
        }

        return $q;
    }
}
