<?php

namespace App\Actions\Teams;

use App\Enums\TeamMemberRole;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a manager or telecaller to a sales team.
 *
 *  - A telecaller has ONE active team (decision D): adding them to another team moves them,
 *    closing the old membership (history is kept; their assignments keep the old team).
 *  - Managers may manage several teams.
 *  - The person must be active and hold the permission the membership is for
 *    (telecaller → leads.work, manager → leads.view.team), so the membership is meaningful.
 */
final class AddTeamMember
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return Team|null the team the telecaller was moved from, if any
     */
    public function handle(User $actor, Team $team, User $user, TeamMemberRole $role): ?Team
    {
        $this->assertEligible($team, $user, $role);

        try {
            return DB::transaction(function () use ($actor, $team, $user, $role) {
                // Serialize membership changes for this person.
                User::query()->whereKey($user->getKey())->lockForUpdate()->first();

                if ($team->activeMemberships()->where('user_id', $user->getKey())->exists()) {
                    throw ValidationException::withMessages(['user_id' => __(':name is already a member of this team.', ['name' => $user->name])]);
                }

                $movedFrom = null;

                if ($role === TeamMemberRole::Telecaller) {
                    $current = TeamMember::query()->active()
                        ->where('user_id', $user->getKey())
                        ->where('member_role', TeamMemberRole::Telecaller->value)
                        ->with('team')
                        ->first();

                    if ($current !== null) {
                        $movedFrom = $current->team;
                        $this->close($current, $actor, 'team_member.moved_out');
                    }
                }

                $member = new TeamMember([
                    'team_id' => $team->getKey(),
                    'user_id' => $user->getKey(),
                    'member_role' => $role,
                    'joined_at' => now(),
                ]);
                $member->added_by = $actor->getKey();
                $member->save();

                $this->audit->record('team_member.added', $member, [], [
                    'team' => $team->name,
                    'user' => $user->name,
                    'member_role' => $role->value,
                    'moved_from_team' => $movedFrom?->name,
                ]);

                return $movedFrom;
            });
        } catch (UniqueConstraintViolationException) {
            // Database safety net (one active membership per team, one active team per telecaller).
            throw ValidationException::withMessages(['user_id' => __('This membership changed at the same time. Please try again.')]);
        }
    }

    public function close(TeamMember $member, User $actor, string $action = 'team_member.removed'): void
    {
        $member->left_at = now();
        $member->removed_by = $actor->getKey();
        $member->save();

        $this->audit->record($action, $member, [], [
            'team' => $member->team?->name,
            'user' => $member->user?->name,
            'member_role' => $member->member_role->value,
        ]);
    }

    private function assertEligible(Team $team, User $user, TeamMemberRole $role): void
    {
        if (! $team->is_active) {
            throw ValidationException::withMessages(['user_id' => __('This team is inactive. Activate it before adding members.')]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['user_id' => __(':name is deactivated.', ['name' => $user->name])]);
        }

        $required = $role === TeamMemberRole::Telecaller ? 'leads.work' : 'leads.view.team';

        if (! $user->checkPermissionTo($required)) {
            throw ValidationException::withMessages(['user_id' => $role === TeamMemberRole::Telecaller
                ? __(':name\'s role cannot work leads, so they cannot be a telecaller in a team.', ['name' => $user->name])
                : __(':name\'s role cannot view team leads, so they cannot manage a team.', ['name' => $user->name])]);
        }
    }
}
