<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Auth\AccountAccess;
use App\Support\Auth\Impersonation;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Stores when and from where each user last signed in (also for "remember me" logins).
 */
class RecordSuccessfulLogin
{
    public function __construct(private readonly Request $request) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        // A remembered session of a deactivated account is about to be rejected: not a login.
        if (! $user instanceof User || AccountAccess::denialReason($user) !== null) {
            return;
        }

        // A Client Admin switching into (or back from) another account is not a sign-in.
        if ($this->request->hasSession() && $this->request->session()->has(Impersonation::SESSION_KEY)) {
            return;
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $this->request->ip(),
        ]);

        User::withoutTimestamps(fn () => $user->saveQuietly());
    }
}
