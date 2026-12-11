<?php

namespace App\Actions\Users;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PrivilegeGuard;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Creates a user in the current organization with exactly one role.
 */
final class CreateUser
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, password: string}  $data
     */
    public function handle(User $actor, array $data, Role $role): User
    {
        $this->guard->assertCanAssignRole($actor, $role);

        return DB::transaction(function () use ($data, $role) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $user->organization_id = $this->tenant->id();
            $user->status = UserStatus::Active;
            // Created by an administrator who vouches for the address: no verification email.
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole($role);

            $this->audit->record('user.created', $user, [], [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $role->name,
            ]);

            return $user;
        });
    }
}
