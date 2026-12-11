<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser hardening for every web response.
 *
 * The Content-Security-Policy deliberately restricts only what cannot break the app (framing,
 * <base>, form targets, plugins): script/style sources are left to a later, nonce-based policy,
 * because the Vite dev server and the theme bootstrap script are inline/cross-origin.
 * Headers a response already set (e.g. a download) are kept.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
        ];

        if ($request->isSecure() && config('crm.security.hsts')) {
            $headers['Strict-Transport-Security'] = 'max-age='.max(0, (int) config('crm.security.hsts_max_age')).'; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
