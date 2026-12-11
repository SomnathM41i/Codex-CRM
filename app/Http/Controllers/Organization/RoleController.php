<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\SaveRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\RoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions\PermissionCatalogue;
use App\Support\Permissions\PrivilegeGuard;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization roles. {role} is bound with an explicit organization filter (routes file),
 * because the Role model has no tenant scope.
 */
class RoleController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PrivilegeGuard $guard,
    ) {}

    public function index(Request $request): Response
    {
        $counts = DB::table('model_has_roles')
            ->where('organization_id', $this->tenant->id())
            ->groupBy('role_id')
            ->pluck(DB::raw('count(*)'), 'role_id');

        $roles = Role::query()->forOrganization((int) $this->tenant->id())->with('permissions')
            ->orderByDesc('is_system')->orderBy('name')->get()
            ->map(fn (Role $role) => [
                ...$this->present($role, $request->user()),
                'users_count' => (int) ($counts[$role->id] ?? 0),
            ]);

        return Inertia::render('organization/roles/index', ['roles' => $roles]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('organization/roles/form', [
            'role' => null,
            'catalogue' => $this->catalogue($request->user()),
        ]);
    }

    public function store(RoleRequest $request, SaveRole $save): RedirectResponse
    {
        $role = $save->handle($request->user(), null, $request->validated());

        return redirect()->route('roles.index')->with('success', __('Role :name created.', ['name' => $role->name]));
    }

    public function edit(Request $request, Role $role): Response
    {
        $role->load('permissions');

        return Inertia::render('organization/roles/form', [
            'role' => $this->present($role, $request->user()),
            'catalogue' => $this->catalogue($request->user()),
        ]);
    }

    public function update(RoleRequest $request, Role $role, SaveRole $save): RedirectResponse
    {
        $save->handle($request->user(), $role, $request->validated());

        return redirect()->route('roles.index')->with('success', __('Role :name saved.', ['name' => $role->name]));
    }

    public function destroy(Request $request, Role $role, DeleteRole $delete): RedirectResponse
    {
        $delete->handle($request->user(), $role);

        return redirect()->route('roles.index')->with('success', __('Role :name deleted.', ['name' => $role->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Role $role, User $actor): array
    {
        $permissions = $role->permissions->pluck('name')->sort()->values();
        $locked = $role->system_key === Role::CLIENT_ADMIN;

        return [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'locked' => $locked,
            'editable' => ! $locked && $this->guard->canGrant($actor, $permissions),
            'permissions' => $permissions,
        ];
    }

    /**
     * Catalogue grouped for the form; permissions the actor cannot grant are marked.
     *
     * @return list<array{group: string, permissions: list<array{name: string, label: string, grantable: bool}>}>
     */
    private function catalogue(User $actor): array
    {
        $groups = [];

        foreach (PermissionCatalogue::definitions() as $name => [$group, $label]) {
            $groups[$group][] = ['name' => $name, 'label' => $label, 'grantable' => $this->guard->canGrant($actor, [$name])];
        }

        return array_map(fn (string $group, array $permissions) => ['group' => $group, 'permissions' => $permissions], array_keys($groups), $groups);
    }
}
