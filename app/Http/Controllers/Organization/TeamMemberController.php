<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Teams\AddTeamMember;
use App\Actions\Teams\RemoveTeamMember;
use App\Enums\TeamMemberRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\TeamMemberRequest;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TeamMemberController extends Controller
{
    public function store(TeamMemberRequest $request, Team $team, AddTeamMember $add): RedirectResponse
    {
        $user = User::query()->findOrFail($request->integer('user_id'));
        $role = TeamMemberRole::from($request->string('member_role')->toString());

        $movedFrom = $add->handle($request->user(), $team, $user, $role);

        return back()->with('success', $movedFrom
            ? __(':name was moved from :from to this team.', ['name' => $user->name, 'from' => $movedFrom->name])
            : __(':name was added as :role.', ['name' => $user->name, 'role' => strtolower($role->label())]));
    }

    public function destroy(Request $request, Team $team, TeamMember $member, RemoveTeamMember $remove): RedirectResponse
    {
        abort_unless((int) $member->team_id === (int) $team->getKey(), 404);

        $remove->handle($request->user(), $member);

        return back()->with('success', __('Member removed. Their past work stays in the team history.'));
    }
}
