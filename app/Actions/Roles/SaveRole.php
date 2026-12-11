<?php

namespace App\Actions\Roles;

use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PermissionCatalogue;
use App\Support\Permissions\PrivilegeGuard;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Creates a custom role or updates a role's name, description and permissions.
 * Organizations only combine catalogue permissions; they never invent new ones.
 */
final class SaveRole
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, description?: string|null, permissions: list<string>}  $data
     */
    public function handle(User $actor, ?Role $role, array $data): Role
    {
        $permissions = array_values(array_intersect($data['permissions'], PermissionCatalogue::names()));

        if ($role !== null) {
            $this->guard->assertRoleIsEditable($actor, $role, 'permissions');
        }

        $this->guard->assertCanGrant($actor, $permissions);

        return DB::transaction(function () use ($role, $data, $permissions) {
            $isNew = $role === null;
            $oldPermissions = $isNew ? [] : $role->permissions->pluck('name')->sort()->values()->all();

            $role ??= new Role([
                'guard_name' => PermissionCatalogue::GUARD,
                'organization_id' => $this->tenant->id(),
                'is_system' => false,
            ]);

            // System role names stay recognizable; only custom roles can be renamed.
            if (! $role->is_system) {
                $role->name = $data['name'];
            }
            $role->description = $data['description'] ?? null;

            [$old, $new] = AuditLogger::changes($role);
            $role->save();
            $role->syncPermissions($permissions);

            $sorted = collect($permissions)->sort()->values()->all();
            if ($sorted !== $oldPermissions) {
                $old['permissions'] = $oldPermissions;
                $new['permissions'] = $sorted;
            }

            if ($isNew || $new !== []) {
                $this->audit->record($isNew ? 'role.created' : 'role.updated', $role, $isNew ? [] : $old, $new);
            }

            return $role;
        });
    }
}
