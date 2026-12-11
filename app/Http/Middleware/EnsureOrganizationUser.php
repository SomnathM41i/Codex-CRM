<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Organization area: only organization staff, and only once the tenant context
 * (set by ResolveTenant from the authenticated user) matches their organization.
 */
class EnsureOrganizationUser
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->user()?->organization_id;

        abort_if(
            $organizationId === null || $this->tenant->id() !== (int) $organizationId,
            Response::HTTP_FORBIDDEN,
        );

        return $next($request);
    }
}
