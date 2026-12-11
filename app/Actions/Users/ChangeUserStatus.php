<?php

namespace App\Actions\Users;

use App\Actions\Assignments\EndUserAssignments;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PrivilegeGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deactivates or reactivates a user. Deactivation signs them out everywhere (User model event
 * → SessionTerminator). Their history keeps them as its author; team memberships stay as
 * history. Their active telecaller assignments go to the review queue and their manager
 * allocations back to the pool, in the same transaction (decision H, OPEN-3).
 */
final class ChangeUserStatus
{
    public function __construct(
        private readonly PrivilegeGuard $guard,
        private readonly AuditLogger $audit,
        private readonly EndUserAssignments $assignments,
    ) {}

    /**
     * @return array{reviews: int, returned: int} leads sent to review / back to the pool
     */
    public function deactivate(User $actor, User $user, string $reason): array
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages(['reason' => __('You cannot deactivate your own account.')]);
        }

        $this->guard->assertCanManageUser($actor, $user, 'reason');

        return DB::transaction(function () use ($actor, $user, $reason) {
            if ($this->guard->isClientAdmin($user)) {
                $this->guard->assertKeepsAnActiveClientAdmin($user, 'reason');
            }

            $this->change($user, UserStatus::Active, UserStatus::Inactive, $reason, $actor);

            return $this->assignments->forDeactivatedUser($actor, $user, $reason);
        });
    }

    public function reactivate(User $actor, User $user, string $reason): void
    {
        $this->guard->assertCanManageUser($actor, $user, 'reason');

        DB::transaction(fn () => $this->change($user, UserStatus::Inactive, UserStatus::Active, $reason, $actor));
    }

    private function change(User $user, UserStatus $from, UserStatus $to, string $reason, User $actor): void
    {
        if ($user->status !== $from) {
            throw ValidationException::withMessages(['reason' => __('This user is already :status.', ['status' => strtolower($user->status->label())])]);
        }

        $user->status = $to;
        $user->deactivated_at = $to === UserStatus::Inactive ? now() : null;
        $user->deactivated_by = $to === UserStatus::Inactive ? $actor->getKey() : null;
        $user->save();

        $this->audit->record(
            $to === UserStatus::Inactive ? 'user.deactivated' : 'user.reactivated',
            $user,
            ['status' => $from->value],
            ['status' => $to->value, 'reason' => $reason],
        );
    }
}
