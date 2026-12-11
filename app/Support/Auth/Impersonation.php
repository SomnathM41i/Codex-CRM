<?php

namespace App\Support\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Permissions\PrivilegeGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Log in as": a Client Admin works inside the account of one of their organization's staff
 * (Sales Managers, Telecallers, custom roles) without knowing that person's password.
 *
 * Rules:
 *  - only a Client Admin, and only for an ACTIVE user of the SAME organization who is not a
 *    Client Admin (no lateral move between admins) and not themselves;
 *  - the admin's id is kept in the session; every request re-checks that the admin is still an
 *    active Client Admin of that organization (GuardImpersonation), otherwise the session ends;
 *  - start and end are audited, and every audit entry written meanwhile carries impersonated_by;
 *  - the impersonated person's password, 2FA and profile cannot be changed meanwhile.
 */
final class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    public function __construct(
        private readonly PrivilegeGuard $privileges,
        private readonly AuditLogger $audit,
    ) {}

    /** Why $actor may not log in as $target, or null when allowed. */
    public function refusal(User $actor, User $target): ?string
    {
        return match (true) {
            $actor->organization_id === null || ! $this->privileges->isClientAdmin($actor) => __('Only a Client Admin can log in as another user.'),
            (int) $target->organization_id !== (int) $actor->organization_id => __('This user is not in your organization.'),
            $target->is($actor) => __('You are already signed in as yourself.'),
            $target->status !== UserStatus::Active => __('This user is deactivated.'),
            $this->privileges->isClientAdmin($target) => __('You cannot log in as another Client Admin.'),
            default => null,
        };
    }

    public function start(Request $request, User $actor, User $target): void
    {
        $this->audit->record('user.impersonation_started', $target, [], [
            'name' => $target->name,
            'email' => $target->email,
            'by' => $actor->name,
        ]);

        // Set before login(): the Login listener sees it and does not record this as the
        // target's own sign-in. login() regenerates the session id and keeps this value.
        $request->session()->put(self::SESSION_KEY, (int) $actor->getKey());
        Auth::guard('web')->login($target);
        $request->session()->regenerateToken();
    }

    /**
     * Switches back to the admin. Returns false when the admin may no longer be signed in
     * (the whole session is then ended by the caller).
     */
    public function stop(Request $request): bool
    {
        $impersonator = $this->impersonator($request);
        /** @var User|null $current */
        $current = $request->user();

        if ($impersonator === null || ! $this->stillAllowed($impersonator, $current)) {
            return false;
        }

        Auth::guard('web')->login($impersonator);
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerateToken();

        if ($current instanceof User) {
            $this->audit->record('user.impersonation_ended', $current, [], [
                'name' => $current->name,
                'by' => $impersonator->name,
            ]);
        }

        return true;
    }

    public function active(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::SESSION_KEY);
    }

    public function impersonator(Request $request): ?User
    {
        if (! $this->active($request)) {
            return null;
        }

        return User::query()->withoutGlobalScopes()->find((int) $request->session()->get(self::SESSION_KEY));
    }

    /** The admin is still an active Client Admin of the impersonated user's organization. */
    public function stillAllowed(User $impersonator, ?User $current): bool
    {
        return AccountAccess::denialReason($impersonator) === null
            && $impersonator->organization_id !== null
            && $current instanceof User
            && (int) $impersonator->organization_id === (int) $current->organization_id
            && $this->privileges->isClientAdmin($impersonator);
    }
}
