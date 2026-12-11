<?php

namespace App\Actions\Teams;

use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ends a team membership. The row stays as history (left_at), never deleted.
 */
final class RemoveTeamMember
{
    public function __construct(private readonly AddTeamMember $members) {}

    public function handle(User $actor, TeamMember $member): void
    {
        if ($member->left_at !== null) {
            throw ValidationException::withMessages(['member' => __('This person has already left the team.')]);
        }

        DB::transaction(fn () => $this->members->close($member->loadMissing('team', 'user'), $actor));
    }
}
