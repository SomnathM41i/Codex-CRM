<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the tenant context from the AUTHENTICATED USER only — never from request input.
 * Platform users have no organization, so no tenant context is set for them.
 */
class ResolveTenant
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenant->clear();

        $organizationId = $request->user()?->organization_id;

        if ($organizationId !== null) {
            $this->tenant->set((int) $organizationId);
        }

        return $next($request);
    }

    public function terminate(): void
    {
        $this->tenant->clear();
    }
}
