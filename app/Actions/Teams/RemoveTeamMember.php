<?php

namespace App\Actions\Teams;

use App\Actions\Assignments\EndUserAssignments;
use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\TeamMemberRole;
use App\Models\LeadAssignment;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ends a team membership. The row stays as history (left_at), never deleted.
 *
 *  - A telecaller keeps their active assignments: each keeps its team snapshot and stays
 *    supervised by this team until it ends (OPEN-5). The caller is told how many, so they can
 *    revoke them from the lead list.
 *  - A manager who no longer manages any team gives their open allocations back to the pool
 *    (OPEN-3): nobody could distribute them otherwise.
 */
final class RemoveTeamMember
{
    public function __construct(
        private readonly AddTeamMember $members,
        private readonly EndUserAssignments $assignments,
    ) {}

    /**
     * @return array{active_leads: int, returned: int}
     */
    public function handle(User $actor, TeamMember $member): array
    {
        if ($member->left_at !== null) {
            throw ValidationException::withMessages(['member' => __('This person has already left the team.')]);
        }

        return DB::transaction(function () use ($actor, $member) {
            $this->members->close($member->loadMissing('team', 'user'), $actor);
            $user = $member->user;
            if ($user === null) {
                return ['active_leads' => 0, 'returned' => 0];
            }

            if ($member->member_role === TeamMemberRole::Manager) {
                $returned = $user->managedTeamIds() === []
                    ? $this->assignments->returnAllocations($actor, $user, AssignmentEndReason::ManagerRemoved, __('No longer manages a team'))
                    : 0;

                return ['active_leads' => 0, 'returned' => $returned];
            }

            $active = LeadAssignment::query()->where('assignee_id', $user->id)->where('team_id', $member->team_id)
                ->where('kind', AssignmentKind::Telecaller->value)->where('status', AssignmentStatus::Active->value)->count();

            return ['active_leads' => $active, 'returned' => 0];
        });
    }
}
