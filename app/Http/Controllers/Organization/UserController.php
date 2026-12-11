<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Users\ChangeUserStatus;
use App\Actions\Users\CreateUser;
use App\Actions\Users\SetUserPassword;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\SetPasswordRequest;
use App\Http\Requests\Organization\UserRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Auth\Impersonation;
use App\Support\Permissions\PrivilegeGuard;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization users. Every query runs inside the user's own organization (lenient User scope
 * with the tenant set); roles are always looked up with an explicit organization filter.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PrivilegeGuard $guard,
        private readonly Impersonation $impersonation,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $canImpersonate = $actor->checkPermissionTo('users.manage') && $this->guard->isClientAdmin($actor) && ! $this->impersonation->active($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $users = User::query()
            ->with(['roles', 'activeTeamMemberships.team'])
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($filters['role'] ?? null, fn (Builder $q, int $roleId) => $q->whereHas('roles', fn (Builder $r) => $r->whereKey($roleId)))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status->value,
                'role' => $user->getRoleNames()->first(),
                'teams' => $user->activeTeamMemberships->map(fn ($m) => [
                    'name' => $m->team?->name,
                    'member_role' => $m->member_role->value,
                ])->values(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'can_impersonate' => $canImpersonate && $this->impersonation->refusal($actor, $user) === null,
            ]);

        return Inertia::render('organization/users/index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => $this->roles()->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name])->values(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('organization/users/form', [
            'user' => null,
            'roles' => $this->roleOptions($request->user()),
        ]);
    }

    public function store(UserRequest $request, CreateUser $create): RedirectResponse
    {
        $user = $create->handle($request->user(), $request->safe()->except('role_id', 'password_confirmation'), $this->role($request));

        return redirect()->route('users.index')->with('success', __(':name was added.', ['name' => $user->name]));
    }

    public function edit(Request $request, User $user): Response
    {
        $user->load('roles');

        return Inertia::render('organization/users/form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status->value,
                'role_id' => $user->roles->first()?->getKey(),
                'is_self' => $request->user()?->is($user),
                'deactivated_at' => $user->deactivated_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'roles' => $this->roleOptions($request->user()),
        ]);
    }

    public function update(UserRequest $request, User $user, UpdateUser $update): RedirectResponse
    {
        $update->handle($request->user(), $user, $request->safe()->except('role_id'), $this->role($request));

        return redirect()->route('users.index')->with('success', __(':name was updated.', ['name' => $user->name]));
    }

    public function deactivate(ReasonRequest $request, User $user, ChangeUserStatus $status): RedirectResponse
    {
        $moved = $status->deactivate($request->user(), $user, $request->string('reason')->toString());

        $redirect = back()->with('success', __(':name is deactivated and was signed out.', ['name' => $user->name]));
        $notes = array_filter([
            $moved['reviews'] > 0 ? trans_choice(':count assigned lead went to the review queue.|:count assigned leads went to the review queue.', $moved['reviews']) : null,
            $moved['returned'] > 0 ? trans_choice(':count allocated lead went back to the pool.|:count allocated leads went back to the pool.', $moved['returned']) : null,
        ]);

        return $notes === [] ? $redirect : $redirect->with('warning', implode(' ', $notes));
    }

    public function reactivate(ReasonRequest $request, User $user, ChangeUserStatus $status): RedirectResponse
    {
        $status->reactivate($request->user(), $user, $request->string('reason')->toString());

        return back()->with('success', __(':name is active again.', ['name' => $user->name]));
    }

    public function password(SetPasswordRequest $request, User $user, SetUserPassword $setPassword): RedirectResponse
    {
        $setPassword->handle($request->user(), $user, $request->string('password')->toString());

        return back()->with('success', __('New password set for :name. Their other sessions were signed out.', ['name' => $user->name]));
    }

    private function role(Request $request): Role
    {
        return $this->roles()->firstOrFail(fn (Role $role) => $role->id === $request->integer('role_id'));
    }

    /**
     * @return Collection<int, Role>
     */
    private function roles()
    {
        return Role::query()->forOrganization((int) $this->tenant->id())->with('permissions')->orderByDesc('is_system')->orderBy('name')->get();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function roleOptions(User $actor): array
    {
        return $this->roles()->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'assignable' => $this->guard->canGrant($actor, $role->permissions->pluck('name')),
        ])->values()->all();
    }
}
