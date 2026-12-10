<?php

namespace App\Support\Auth;

use App\Models\User;

/**
 * The single rule for "may this account use the application right now?".
 * Used at login (Fortify) and on every authenticated request (EnsureAccountActive).
 */
final class AccountAccess
{
    /**
     * Null when the account may sign in; otherwise the message shown to the person.
     */
    public static function denialReason(User $user): ?string
    {
        // Soft-deleted users never get here: the user provider excludes them, so their sessions
        // and "remember me" logins resolve to no user at all.
        if (! $user->isActive()) {
            return __('Your account has been deactivated. Please contact your administrator.');
        }

        if ($user->isPlatformUser()) {
            return null;
        }

        // Soft-deleted organizations resolve to null and are denied as well.
        $organization = $user->organization;

        if ($organization === null || ! $organization->isActive()) {
            return __('Your organization\'s access is currently suspended. Please contact support.');
        }

        return null;
    }
}
