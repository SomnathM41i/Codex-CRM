<?php

namespace App\Jobs\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;

/**
 * Queued-job middleware: runs the job inside the organization it was dispatched for,
 * then restores the previous context (workers process many organizations' jobs).
 */
class WithTenantContext
{
    public function __construct(public readonly int $organizationId) {}

    public function handle(object $job, Closure $next): mixed
    {
        return app(TenantContext::class)->runAs($this->organizationId, fn () => $next($job));
    }
}
