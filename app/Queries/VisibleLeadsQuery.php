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

        return $query->where(function (Builder $visible) use ($user, $viaTeams, $viaWork, $teamIds): void {
            if ($viaTeams) {
                $visible->orWhereExists(fn (QueryBuilder $q) => $this->openAllocationTo($q, $user));

                if ($teamIds !== []) {
                    $visible->orWhereExists(fn (QueryBuilder $q) => $this->assignmentUnderTeams($q, $teamIds))
                        ->orWhereExists(fn (QueryBuilder $q) => $this->reviewOfTeams($q, $teamIds));
                }
            }

            if ($viaWork) {
                $visible->orWhereExists(fn (QueryBuilder $q) => $this->activeTelecallerAssignmentOf($q, $user));
            }

            // Team permission but no managed team and no allocation: the OR group still needs a member.
            $visible->orWhereRaw('1 = 0');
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
            ->whereExists(fn (QueryBuilder $q) => $this->activeTelecallerAssignmentOf($q, $user))
            ->exists();
    }

    private function eligible(User $user): bool
    {
        return $user->organization_id !== null
            && $user->isActive()
            && $this->tenant->id() === (int) $user->organization_id;
    }

    private function openAllocationTo(QueryBuilder $q, User $user): void
    {
        $q->selectRaw('1')->from('lead_assignments as alloc')
            ->whereColumn('alloc.lead_id', 'leads.id')
            ->whereColumn('alloc.organization_id', 'leads.organization_id')
            ->where('alloc.kind', AssignmentKind::ManagerAllocation->value)
            ->where('alloc.assignee_id', $user->getKey())
            ->whereIn('alloc.status', AssignmentStatus::OPEN);
    }

    /**
     * @param  list<int>  $teamIds
     */
    private function assignmentUnderTeams(QueryBuilder $q, array $teamIds): void
    {
        $q->selectRaw('1')->from('lead_assignments as team_asg')
            ->whereColumn('team_asg.lead_id', 'leads.id')
            ->whereColumn('team_asg.organization_id', 'leads.organization_id')
            ->whereIn('team_asg.team_id', $teamIds);
    }

    /**
     * @param  list<int>  $teamIds
     */
    private function reviewOfTeams(QueryBuilder $q, array $teamIds): void
    {
        $q->selectRaw('1')->from('lead_reviews as team_rev')
            ->whereColumn('team_rev.lead_id', 'leads.id')
            ->whereColumn('team_rev.organization_id', 'leads.organization_id')
            ->whereIn('team_rev.team_id', $teamIds);
    }

    /**
     * §5.4: current assignment is a telecaller assignment to me, active, and expires in the future.
     */
    private function activeTelecallerAssignmentOf(QueryBuilder $q, User $user): void
    {
        $q->selectRaw('1')->from('lead_assignments as cur')
            ->whereColumn('cur.id', 'leads.current_assignment_id')
            ->whereColumn('cur.organization_id', 'leads.organization_id')
            ->where('cur.kind', AssignmentKind::Telecaller->value)
            ->where('cur.assignee_id', $user->getKey())
            ->where('cur.status', AssignmentStatus::Active->value)
            ->where('cur.expires_at', '>', now());
    }
}
