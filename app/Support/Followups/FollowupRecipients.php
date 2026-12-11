<?php

namespace App\Support\Followups;

use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Models\LeadFollowup;
use App\Models\LeadReview;
use App\Models\TeamMember;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Who should hear about a pending follow-up (§5.7, §5.12):
 *  - lead assigned: the person it is assigned to (transfers keep this the current telecaller);
 *  - lead waiting for review: the managers reviewing that team, else the Client Admin reviewers;
 *  - lead on hold: the manager holding it;
 *  - lead in the pool or allocated: its owner while they can still see the lead, else the
 *    Client Admin reviewers.
 * Follow-ups whose lead is waiting for review or on hold are "parked".
 * Must run inside the organization's tenant context.
 */
final class FollowupRecipients
{
    /** @var array<int, User|null> */
    private array $users = [];

    /** @var Collection<int, User>|null */
    private ?Collection $allReviewers = null;

    public function __construct(
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly AssignmentAuthority $authority,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  Collection<int, LeadFollowup>  $followups  with `lead` loaded
     * @return array<int, array{user: User, ids: list<int>, parked: int}> keyed by user id
     */
    public function group(Collection $followups): array
    {
        $reviewTeams = LeadReview::query()
            ->whereIn('lead_id', $followups->pluck('lead_id')->unique()->all())
            ->where('status', ReviewStatus::Pending->value)
            ->pluck('team_id', 'lead_id');

        $groups = [];
        foreach ($followups as $followup) {
            $lead = $followup->lead;
            if ($lead === null) {
                continue;
            }

            $parked = in_array($lead->assignment_state, [LeadAssignmentState::PendingReview, LeadAssignmentState::OnHold], true);
            $recipients = match ($lead->assignment_state) {
                LeadAssignmentState::Assigned => array_filter([$this->user((int) $followup->assigned_to)]),
                LeadAssignmentState::OnHold => array_filter([$this->user((int) $lead->held_by)]),
                LeadAssignmentState::PendingReview => $this->reviewersOf($reviewTeams->get($lead->id)),
                LeadAssignmentState::Available, LeadAssignmentState::Allocated => $this->ownerOrAdmins($followup),
                default => [],
            };

            foreach ($recipients as $user) {
                $groups[$user->id] ??= ['user' => $user, 'ids' => [], 'parked' => 0];
                $groups[$user->id]['ids'][] = (int) $followup->id;
                $groups[$user->id]['parked'] += $parked ? 1 : 0;
            }
        }

        return $groups;
    }

    /** @return list<User> */
    private function ownerOrAdmins(LeadFollowup $followup): array
    {
        $owner = $this->user((int) $followup->assigned_to);
        if ($owner !== null && $followup->lead !== null && $this->visibleLeads->canSee($owner, $followup->lead)) {
            return [$owner];
        }

        return $this->allReviewers()->values()->all();
    }

    /**
     * Who reviews a lead of this team: its active managers who review teams, else the reviewers
     * of the whole organization. Also used for "leads waiting for review" notifications.
     *
     * @return list<User>
     */
    public function reviewersOf(mixed $teamId): array
    {
        if ($teamId !== null) {
            $managers = TeamMember::query()->active()->where('team_id', (int) $teamId)
                ->where('member_role', TeamMemberRole::Manager->value)->pluck('user_id')
                ->map(fn ($id) => $this->user((int) $id))
                ->filter(fn (?User $u) => $u !== null && $this->authority->reviewsTeams($u))
                ->values()->all();
            if ($managers !== []) {
                return $managers;
            }
        }

        return $this->allReviewers()->values()->all();
    }

    /** @return Collection<int, User> */
    private function allReviewers(): Collection
    {
        return $this->allReviewers ??= User::query()->where('organization_id', $this->organizationId())->where('status', UserStatus::Active->value)->get()
            ->filter(fn (User $u) => $this->authority->reviewsAll($u))
            ->keyBy('id');
    }

    private function user(int $id): ?User
    {
        if ($id === 0) {
            return null;
        }
        if (! array_key_exists($id, $this->users)) {
            // users are not tenant-scoped: filter by organization explicitly
            $user = User::query()->where('organization_id', $this->organizationId())->find($id);
            $this->users[$id] = $user !== null && $user->isActive() ? $user : null;
        }

        return $this->users[$id];
    }

    private function organizationId(): int
    {
        return $this->tenant->id() ?? throw new \LogicException('Follow-up recipients need a tenant.');
    }
}
