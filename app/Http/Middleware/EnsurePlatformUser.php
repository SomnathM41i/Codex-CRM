<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform area (/platform): only Codex platform staff. When configured, platform staff
 * must have two-factor authentication confirmed before they can use it.
 */
class EnsurePlatformUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isPlatformUser(), Response::HTTP_FORBIDDEN);

        if (config('crm.security.platform_requires_two_factor') && $user->two_factor_confirmed_at === null) {
            return redirect()->route('security.edit')
                ->with('error', __('Platform accounts must turn on two-factor authentication before using the platform area.'));
        }

        return $next($request);
    }
}
