<?php

namespace App\Actions\Roles;

use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PrivilegeGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a custom role that nobody holds. System roles can never be deleted.
 */
final class DeleteRole
{
    public function __construct(
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => __('Built-in roles cannot be deleted.')]);
        }

        $this->guard->assertCanGrant($actor, $role->permissions->pluck('name'), 'role');

        DB::transaction(function () use ($role) {
            $holders = DB::table('model_has_roles')->where('role_id', $role->getKey())->lockForUpdate()->count();

            if ($holders > 0) {
                throw ValidationException::withMessages([
                    'role' => trans_choice('{1} 1 user still has this role. Give them another role first.|[2,*] :count users still have this role. Give them another role first.', $holders),
                ]);
            }

            $this->audit->record('role.deleted', $role, [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ]);

            $role->delete();
        });
    }
}
