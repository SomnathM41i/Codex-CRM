<?php

namespace App\Support\Permissions;

use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Privilege-escalation rules for user and role management (PROJECT_ARCHITECTURE.md §7):
 *  - nobody can grant permissions they do not hold themselves,
 *  - nobody can manage a user or role that is more powerful than they are,
 *  - the Client Admin system role is locked,
 *  - every organization keeps at least one active Client Admin.
 *
 * Holders of the locked Client Admin system role are the top of their organization: they may
 * grant every catalogue permission (their own role deliberately omits narrow ones such as
 * leads.work, which they still need to hand out). Everyone else is limited to what they hold.
 *
 * Failures are reported as validation errors on the given field, so forms show them inline.
 */
final class PrivilegeGuard
{
    /**
     * @param  iterable<string>  $permissions
     */
    public function canGrant(User $actor, iterable $permissions): bool
    {
        return $this->missingFrom($actor, $permissions)->isEmpty();
    }

    /**
     * @param  iterable<string>  $permissions
     */
    public function assertCanGrant(User $actor, iterable $permissions, string $field = 'permissions'): void
    {
        $missing = $this->missingFrom($actor, $permissions);

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => __('You cannot grant permissions you do not have yourself: :list.', ['list' => $missing->implode(', ')]),
            ]);
        }
    }

    public function assertCanAssignRole(User $actor, Role $role, string $field = 'role_id'): void
    {
        $this->assertCanGrant($actor, $role->permissions->pluck('name'), $field);
    }

    /** The actor must hold every permission the target user holds. */
    public function assertCanManageUser(User $actor, User $target, string $field = 'user'): void
    {
        if ($this->isClientAdmin($actor)) {
            return;
        }

        $missing = $this->permissionsOf($target)->diff($this->permissionsOf($actor));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => __('This user has permissions you do not have, so you cannot change their account.'),
            ]);
        }
    }

    public function assertRoleIsEditable(User $actor, Role $role, string $field = 'role'): void
    {
        if ($role->is_system && $role->system_key === Role::CLIENT_ADMIN) {
            throw ValidationException::withMessages([$field => __('The Client Admin role is locked and cannot be changed.')]);
        }

        $this->assertCanGrant($actor, $role->permissions->pluck('name'), $field);
    }

    /**
     * Call inside the transaction that deactivates or re-roles $user. Locks the organization
     * row so two administrators cannot remove each other at the same moment.
     */
    public function assertKeepsAnActiveClientAdmin(User $user, string $field = 'user'): void
    {
        $organizationId = (int) $user->organization_id;
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first();

        $clientAdminRoleId = Role::systemRole($organizationId, Role::CLIENT_ADMIN)->getKey();

        $others = DB::table('model_has_roles as mr')
            ->join('users as u', 'u.id', '=', 'mr.model_id')
            ->where('mr.role_id', $clientAdminRoleId)
            ->where('mr.model_type', $user->getMorphClass())
            ->where('mr.organization_id', $organizationId)
            ->where('u.organization_id', $organizationId)
            ->where('u.status', UserStatus::Active->value)
            ->whereNull('u.deleted_at')
            ->where('u.id', '!=', $user->getKey())
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                $field => __('Every organization needs at least one active Client Admin. Make someone else a Client Admin first.'),
            ]);
        }
    }

    public function isClientAdmin(User $user): bool
    {
        return $user->roles->contains(fn ($role) => $role->getAttribute('system_key') === Role::CLIENT_ADMIN);
    }

    /**
     * Permissions in $permissions that $actor may not hand out (none for Client Admins).
     *
     * @param  iterable<string>  $permissions
     * @return Collection<int, string>
     */
    private function missingFrom(User $actor, iterable $permissions): Collection
    {
        if ($this->isClientAdmin($actor)) {
            return collect();
        }

        return collect($permissions)->diff($this->permissionsOf($actor))->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function permissionsOf(User $user): Collection
    {
        return $user->getAllPermissions()->pluck('name');
    }
}
