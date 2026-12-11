<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Teams\SaveTeam;
use App\Enums\TeamMemberRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\TeamRequest;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(): Response
    {
        $teams = Team::query()
            ->with(['activeMemberships.user'])
            ->orderByDesc('is_active')->orderBy('name')
            ->get()
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'description' => $team->description,
                'is_active' => $team->is_active,
                'managers' => $team->activeMemberships->where('member_role', TeamMemberRole::Manager)->map(fn (TeamMember $m) => $m->user?->name)->values(),
                'telecallers_count' => $team->activeMemberships->where('member_role', TeamMemberRole::Telecaller)->count(),
            ]);

        return Inertia::render('organization/teams/index', ['teams' => $teams]);
    }

    public function create(): Response
    {
        return Inertia::render('organization/teams/form', ['team' => null]);
    }

    public function store(TeamRequest $request, SaveTeam $save): RedirectResponse
    {
        $team = $save->handle(null, $request->validated());

        return redirect()->route('teams.show', $team)->with('success', __('Team :name created. Now add its members.', ['name' => $team->name]));
    }

    public function show(Request $request, Team $team): Response
    {
        $team->load(['memberships' => fn ($q) => $q->with(['user', 'addedBy', 'removedBy'])->orderByDesc('joined_at')]);
        $members = $team->memberships;
        $canManage = $request->user()?->checkPermissionTo('teams.manage') ?? false;

        return Inertia::render('organization/teams/show', [
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'description' => $team->description,
                'is_active' => $team->is_active,
            ],
            'members' => $members->whereNull('left_at')->map(fn (TeamMember $m) => $this->presentMember($m))->values(),
            'history' => $members->whereNotNull('left_at')->map(fn (TeamMember $m) => $this->presentMember($m))->values(),
            'candidates' => $canManage ? $this->candidates() : [],
            'canManage' => $canManage,
        ]);
    }

    public function edit(Team $team): Response
    {
        return Inertia::render('organization/teams/form', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'description' => $team->description, 'is_active' => $team->is_active],
        ]);
    }

    public function update(TeamRequest $request, Team $team, SaveTeam $save): RedirectResponse
    {
        $save->handle($team, $request->validated());

        return redirect()->route('teams.show', $team)->with('success', __('Team saved.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMember(TeamMember $member): array
    {
        return [
            'id' => $member->id,
            'user_id' => $member->user_id,
            'name' => $member->user?->name,
            'email' => $member->user?->email,
            'user_active' => $member->user?->isActive() ?? false,
            'member_role' => $member->member_role->value,
            'joined_at' => $member->joined_at->toIso8601String(),
            'left_at' => $member->left_at?->toIso8601String(),
            'added_by' => $member->addedBy?->name,
            'removed_by' => $member->removedBy?->name,
        ];
    }

    /**
     * Active people of the organization who could be added, with what they can be.
     *
     * @return list<array<string, mixed>>
     */
    private function candidates(): array
    {
        return User::query()->where('status', 'active')->with(['permissions', 'roles.permissions', 'activeTeamMemberships.team'])->orderBy('name')->get()
            ->map(function (User $user) {
                $permissions = $user->getAllPermissions()->pluck('name');
                $telecallerTeam = $user->activeTeamMemberships->firstWhere('member_role', TeamMemberRole::Telecaller);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->getRoleNames()->first(),
                    'can_be_telecaller' => $permissions->contains('leads.work'),
                    'can_be_manager' => $permissions->contains('leads.view.team'),
                    'current_telecaller_team' => $telecallerTeam?->team?->name,
                ];
            })
            ->filter(fn (array $c) => $c['can_be_telecaller'] || $c['can_be_manager'])
            ->values()
            ->all();
    }
}
