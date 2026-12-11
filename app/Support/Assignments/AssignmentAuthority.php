<?php

namespace App\Support\Assignments;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\ReviewStatus;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may hand out leads, to whom, and who may change an existing assignment (§5.5, decision E).
 *
 *  - assignments.manage.all (Client Admin): assigns pool leads to any telecaller of an active
 *    team, allocates pool leads to managers, and changes any assignment or allocation.
 *  - assignments.manage.team (Sales Manager): distributes leads allocated to them to telecallers
 *    of teams they manage now, and changes assignments whose team snapshot is one of those teams.
 *  - Telecallers must be in an active team (OPEN-4); the assignment keeps that team as snapshot.
 *
 * Nothing here trusts ids from the request: every recipient is looked up in these lists.
 */
final class AssignmentAuthority
{
    public const MANAGE_ALL = 'assignments.manage.all';

    public const MANAGE_TEAM = 'assignments.manage.team';

    public const REVIEW_ALL = 'reviews.manage.all';

    public const REVIEW_TEAM = 'reviews.manage.team';

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly VisibleLeadsQuery $visibleLeads,
    ) {}

    public function writable(User $user): bool
    {
        return $user->organization_id !== null
            && $user->isActive()
            && ! $this->tenant->isReadOnly()
            && $this->tenant->id() === (int) $user->organization_id;
    }

    /** Assign pool leads to telecallers and allocate them to managers. */
    public function managesAll(User $user): bool
    {
        return $this->writable($user) && $user->checkPermissionTo(self::MANAGE_ALL);
    }

    /** Distribute own allocations and manage the assignments of managed teams. */
    public function managesTeams(User $user): bool
    {
        return $this->writable($user) && $user->checkPermissionTo(self::MANAGE_TEAM);
    }

    public function canAssignAnything(User $user): bool
    {
        return $this->managesAll($user) || $this->managesTeams($user);
    }

    /**
     * Extend, revoke or reassign this telecaller assignment.
     */
    public function canManageAssignment(User $user, LeadAssignment $assignment): bool
    {
        if ($assignment->kind !== AssignmentKind::Telecaller || $assignment->status !== AssignmentStatus::Active) {
            return false;
        }

        if ($this->managesAll($user)) {
            return true;
        }

        return $this->managesTeams($user)
            && $assignment->team_id !== null
            && in_array((int) $assignment->team_id, $user->managedTeamIds(), true);
    }

    /**
     * Take a manager allocation back to the pool: the admin, or the manager who holds it.
     */
    public function canReturnAllocation(User $user, LeadAssignment $assignment): bool
    {
        if ($assignment->kind !== AssignmentKind::ManagerAllocation || $assignment->status !== AssignmentStatus::Active) {
            return false;
        }

        return $this->managesAll($user)
            || ($this->managesTeams($user) && (int) $assignment->assignee_id === (int) $user->id);
    }

    /** Handles every review, including the Client Admin queue (reviews without a team). */
    public function reviewsAll(User $user): bool
    {
        return $this->writable($user) && $user->checkPermissionTo(self::REVIEW_ALL);
    }

    /** Handles the reviews of the teams they manage now. */
    public function reviewsTeams(User $user): bool
    {
        return $this->writable($user) && $user->checkPermissionTo(self::REVIEW_TEAM);
    }

    public function canReviewAnything(User $user): bool
    {
        return $this->reviewsAll($user) || $this->reviewsTeams($user);
    }

    /** Decide this open review (pending or on hold). */
    public function canReview(User $user, LeadReview $review): bool
    {
        if (! in_array($review->status, [ReviewStatus::Pending, ReviewStatus::OnHold], true)) {
            return false;
        }

        return $this->reviewsAll($user)
            || ($this->reviewsTeams($user) && $review->team_id !== null && in_array((int) $review->team_id, $user->managedTeamIds(), true));
    }

    /**
     * Open reviews this user handles.
     *
     * @return Builder<LeadReview>
     */
    public function reviews(User $user): Builder
    {
        $query = LeadReview::query()->whereIn('lead_reviews.status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value]);

        if ($this->reviewsAll($user)) {
            return $query;
        }

        return $this->reviewsTeams($user)
            ? $query->whereIn('lead_reviews.team_id', $user->managedTeamIds())
            : $query->whereRaw('1 = 0');
    }

    /**
     * Reopen a closed lead (OPEN-8): reviewers who may update the lead and can see it.
     */
    public function canReopen(User $user, Lead $lead): bool
    {
        return $lead->closed_at !== null
            && $this->canReviewAnything($user)
            && $user->checkPermissionTo('leads.update')
            && $this->visibleLeads->canSee($user, $lead);
    }

    /**
     * Telecallers this user may give leads to, with their (single) active team.
     *
     * @return Collection<int, array{id: int, name: string, team_id: int, team: string}> keyed by user id
     */
    public function telecallers(User $actor): Collection
    {
        if (! $this->canAssignAnything($actor)) {
            return collect();
        }

        $teamIds = $this->managesAll($actor) ? null : $actor->managedTeamIds();
        if ($teamIds === []) {
            return collect();
        }

        return $this->members(TeamMemberRole::Telecaller, $teamIds)
            ->filter(fn (TeamMember $m) => $m->user !== null && $m->user->checkPermissionTo('leads.work'))
            ->mapWithKeys(fn (TeamMember $m) => [(int) $m->user_id => [
                'id' => (int) $m->user_id,
                'name' => (string) $m->user?->name,
                'team_id' => (int) $m->team_id,
                'team' => (string) $m->team?->name,
            ]])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Managers the admin may allocate leads to: active users managing at least one active team.
     *
     * @return Collection<int, array{id: int, name: string, teams: string}> keyed by user id
     */
    public function managers(User $actor): Collection
    {
        if (! $this->managesAll($actor)) {
            return collect();
        }

        return $this->members(TeamMemberRole::Manager, null)
            ->filter(fn (TeamMember $m) => $m->user !== null && $m->user->checkPermissionTo(self::MANAGE_TEAM))
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => [
                'id' => (int) $rows->first()->user_id,
                'name' => (string) $rows->first()->user?->name,
                'teams' => $rows->map(fn (TeamMember $m) => (string) $m->team?->name)->sort()->implode(', '),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Active teams whose telecallers this user may assign to (for round-robin).
     *
     * @return Collection<int, Team>
     */
    public function teams(User $actor): Collection
    {
        if (! $this->canAssignAnything($actor)) {
            return collect();
        }

        return Team::query()->where('is_active', true)
            ->when(! $this->managesAll($actor), fn ($q) => $q->whereIn('id', $actor->managedTeamIds()))
            ->orderBy('name')->get(['id', 'name', 'rr_last_user_id']);
    }

    /**
     * @param  list<int>|null  $teamIds  null = every active team
     * @return Collection<int, TeamMember>
     */
    private function members(TeamMemberRole $role, ?array $teamIds): Collection
    {
        return TeamMember::query()->active()
            ->where('member_role', $role->value)
            ->when($teamIds !== null, fn ($q) => $q->whereIn('team_id', $teamIds))
            ->whereHas('team', fn ($q) => $q->where('is_active', true))
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active->value))
            ->with(['team:id,name', 'user'])
            ->get();
    }
}
