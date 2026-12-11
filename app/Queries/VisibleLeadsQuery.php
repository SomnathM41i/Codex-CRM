<?php

namespace App\Queries;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadVisibilityScope;
use App\Models\Lead;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * THE single definition of which leads a user may see (PROJECT_ARCHITECTURE.md §2, §5.4, §5.8).
 * Lists, dashboards, reports and LeadPolicy all go through this class.
 *
 *  - leads.view.all  → every lead of the user's organization.
 *  - leads.view.team → leads that (1) are in a review of a team they currently manage,
 *                      (2) are allocated to them (open manager allocation), or
 *                      (3) have any assignment, current or past, under a team they currently manage.
 *  - leads.work      → leads whose CURRENT assignment is a telecaller assignment to them that is
 *                      active and not yet expired — checked against the clock on every query.
 *
 * Fails closed: platform users, inactive users and a tenant context that is not the user's own
 * organization see nothing.
 *
 * Shape (Phase 11 load test): each rule is an uncorrelated `leads.id IN (subquery)` on an indexed
 * table instead of a correlated EXISTS, and a single rule is not wrapped in an OR group, so MySQL
 * can materialize / semi-join it instead of probing every lead of the organization.
 */
final class VisibleLeadsQuery
{
    public const VIEW_ALL = 'leads.view.all';

    public const VIEW_TEAM = 'leads.view.team';

    public const WORK = 'leads.work';

    public function __construct(private readonly TenantContext $tenant) {}

    public function scope(User $user): LeadVisibilityScope
    {
        return match (true) {
            ! $this->eligible($user) => LeadVisibilityScope::None,
            $user->checkPermissionTo(self::VIEW_ALL) => LeadVisibilityScope::Organization,
            $user->checkPermissionTo(self::VIEW_TEAM) => LeadVisibilityScope::Team,
            $user->checkPermissionTo(self::WORK) => LeadVisibilityScope::Own,
            default => LeadVisibilityScope::None,
        };
    }

    /**
     * @return Builder<Lead>
     */
    public function for(User $user): Builder
    {
        $query = Lead::query();

        if (! $this->eligible($user)) {
            return $query->whereRaw('1 = 0');
        }

        // Explicit, in addition to the global organization scope.
        $query->where('leads.organization_id', $user->organization_id);

        if ($user->checkPermissionTo(self::VIEW_ALL)) {
            return $query;
        }

        $viaTeams = $user->checkPermissionTo(self::VIEW_TEAM);
        $viaWork = $user->checkPermissionTo(self::WORK);

        if (! $viaTeams && ! $viaWork) {
            return $query->whereRaw('1 = 0');
        }

        $teamIds = $viaTeams ? $user->managedTeamIds() : [];
        $organizationId = (int) $user->organization_id;
        $rules = [];

        if ($viaTeams) {
            $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->openAllocationTo($organizationId, $user), $bool);

            if ($teamIds !== []) {
                $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->assignmentUnderTeams($organizationId, $teamIds), $bool);
                $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->reviewOfTeams($organizationId, $teamIds), $bool);
            }
        }

        if ($viaWork) {
            $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.current_assignment_id', $this->activeTelecallerAssignmentOf($organizationId, $user), $bool);
        }

        return $this->anyOf($query, $rules);
    }

    /**
     * Narrows a lead query to the team rule on its own (team reports and team exports):
     * leads with an assignment, current or past, under these teams, or a review of these teams,
     * plus leads allocated to $allocatedTo when given. An empty team list keeps only allocations.
     *
     * @param  Builder<Lead>  $query
     * @param  list<int>  $teamIds
     * @return Builder<Lead>
     */
    public function underTeams(Builder $query, array $teamIds, ?User $allocatedTo = null): Builder
    {
        $organizationId = (int) $this->tenant->id();
        $rules = [];

        if ($teamIds !== []) {
            $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->assignmentUnderTeams($organizationId, $teamIds), $bool);
            $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->reviewOfTeams($organizationId, $teamIds), $bool);
        }

        if ($allocatedTo !== null) {
            $rules[] = fn (Builder $q, string $bool) => $q->whereIn('leads.id', $this->openAllocationTo($organizationId, $allocatedTo), $bool);
        }

        return $this->anyOf($query, $rules);
    }

    /**
     * Lead matches at least one rule. No rule = nothing; one rule = plain AND (optimizer-friendly).
     *
     * @param  Builder<Lead>  $query
     * @param  list<callable(Builder<Lead>, string): mixed>  $rules
     * @return Builder<Lead>
     */
    private function anyOf(Builder $query, array $rules): Builder
    {
        if ($rules === []) {
            return $query->whereRaw('1 = 0');
        }

        if (count($rules) === 1) {
            $rules[0]($query, 'and');

            return $query;
        }

        return $query->where(function (Builder $any) use ($rules): void {
            foreach ($rules as $rule) {
                $rule($any, 'or');
            }
        });
    }

    public function canSee(User $user, Lead $lead): bool
    {
        return $this->for($user)->whereKey($lead->getKey())->exists();
    }

    /**
     * The telecaller access rule on its own: this user is working this lead right now.
     */
    public function isWorking(User $user, Lead $lead): bool
    {
        if (! $this->eligible($user) || ! $user->checkPermissionTo(self::WORK)) {
            return false;
        }

        return Lead::query()
            ->whereKey($lead->getKey())
            ->where('leads.organization_id', $user->organization_id)
            ->whereIn('leads.current_assignment_id', $this->activeTelecallerAssignmentOf((int) $user->organization_id, $user))
            ->exists();
    }

    private function eligible(User $user): bool
    {
        return $user->organization_id !== null
            && $user->isActive()
            && $this->tenant->id() === (int) $user->organization_id;
    }

    // Each rule below filters its own table by organization_id as well, so a rule never brings in
    // another organization's ids even before the outer leads.organization_id filter applies.

    private function openAllocationTo(int $organizationId, User $user): QueryBuilder
    {
        return DB::table('lead_assignments as alloc')->select('alloc.lead_id')
            ->where('alloc.organization_id', $organizationId)
            ->where('alloc.kind', AssignmentKind::ManagerAllocation->value)
            ->where('alloc.assignee_id', $user->getKey())
            ->whereIn('alloc.status', AssignmentStatus::OPEN);
    }

    /**
     * @param  list<int>  $teamIds
     */
    private function assignmentUnderTeams(int $organizationId, array $teamIds): QueryBuilder
    {
        return DB::table('lead_assignments as team_asg')->select('team_asg.lead_id')
            ->where('team_asg.organization_id', $organizationId)
            ->whereIn('team_asg.team_id', $teamIds);
    }

    /**
     * @param  list<int>  $teamIds
     */
    private function reviewOfTeams(int $organizationId, array $teamIds): QueryBuilder
    {
        return DB::table('lead_reviews as team_rev')->select('team_rev.lead_id')
            ->where('team_rev.organization_id', $organizationId)
            ->whereIn('team_rev.team_id', $teamIds);
    }

    /**
     * §5.4: current assignment is a telecaller assignment to me, active, and expires in the future.
     * Matched against leads.current_assignment_id, so only the lead's CURRENT assignment counts.
     */
    private function activeTelecallerAssignmentOf(int $organizationId, User $user): QueryBuilder
    {
        return DB::table('lead_assignments as cur')->select('cur.id')
            ->where('cur.organization_id', $organizationId)
            ->where('cur.kind', AssignmentKind::Telecaller->value)
            ->where('cur.assignee_id', $user->getKey())
            ->where('cur.status', AssignmentStatus::Active->value)
            ->where('cur.expires_at', '>', now());
    }
}
