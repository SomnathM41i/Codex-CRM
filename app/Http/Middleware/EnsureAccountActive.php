<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-checks the account on EVERY request, so deactivating a user or suspending an
 * organization takes effect immediately, even for sessions that are already open.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $reason = AccountAccess::denialReason($user);

        if ($reason === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(401, $reason);
        }

        return redirect()->route('login')->withErrors(['email' => $reason]);
    }
}
