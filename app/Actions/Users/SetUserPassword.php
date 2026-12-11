<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\SessionTerminator;
use App\Support\Permissions\PrivilegeGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An administrator sets a new password for another user (e.g. a forgotten password).
 * The user's existing sessions are ended. People change their own password in Settings.
 */
final class SetUserPassword
{
    public function __construct(
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
        private readonly SessionTerminator $sessions,
    ) {}

    public function handle(User $actor, User $user, string $password): void
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages(['password' => __('Change your own password in Settings → Security.')]);
        }

        $this->guard->assertCanManageUser($actor, $user, 'password');

        DB::transaction(function () use ($user, $password) {
            $user->password = $password;
            $user->save();

            // The password value itself is never logged.
            $this->audit->record('user.password_set', $user);

            $userId = (int) $user->getKey();
            DB::afterCommit(fn () => $this->sessions->forUsers([$userId]));
        });
    }
}
