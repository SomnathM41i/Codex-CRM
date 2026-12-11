<?php

namespace App\Actions\Users;

use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PrivilegeGuard;
use Illuminate\Support\Facades\DB;

/**
 * Updates a user's details and (single) role, with the privilege-escalation guards.
 */
final class UpdateUser
{
    public function __construct(
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null}  $data
     */
    public function handle(User $actor, User $user, array $data, Role $role): User
    {
        $this->guard->assertCanManageUser($actor, $user);
        $this->guard->assertCanAssignRole($actor, $role);

        return DB::transaction(function () use ($user, $data, $role) {
            $previousRole = $user->roles->first();
            $roleChanges = $previousRole?->getKey() !== $role->getKey();

            if ($roleChanges && $this->guard->isClientAdmin($user) && $role->system_key !== Role::CLIENT_ADMIN) {
                $this->guard->assertKeepsAnActiveClientAdmin($user, 'role_id');
            }

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
            ]);
            [$old, $new] = AuditLogger::changes($user);
            $user->save();

            if ($roleChanges) {
                $user->syncRoles([$role]);
                $old['role'] = $previousRole?->getAttribute('name');
                $new['role'] = $role->name;
            }

            if ($new !== []) {
                $this->audit->record('user.updated', $user, $old, $new);
            }

            return $user;
        });
    }
}
