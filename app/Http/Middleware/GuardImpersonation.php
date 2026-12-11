<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request while a Client Admin is logged in as someone else:
 *  - ends the whole session when the admin is no longer an active Client Admin of that
 *    organization (deactivated, demoted, organization suspended…);
 *  - refuses account-security changes made on the other person's behalf (password, 2FA,
 *    profile, password confirmation).
 */
class GuardImpersonation
{
    /** Paths that change the signed-in person's own account. */
    private const BLOCKED = ['settings/*', 'user/*'];

    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active($request)) {
            return $next($request);
        }

        $impersonator = $this->impersonation->impersonator($request);
        $current = $request->user();

        if ($impersonator === null || ! $current instanceof User || ! $this->impersonation->stillAllowed($impersonator, $current)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $readsOnly = $request->isMethod('GET') || $request->isMethod('HEAD');
        if ($request->is(...self::BLOCKED) && (! $readsOnly || $request->is('user/*', 'settings/security'))) {
            abort(403, __('Not available while you are logged in as another user.'));
        }

        return $next($request);
    }
}
