<?php

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\WithTenantContext;

/**
 * For queued jobs that work on one organization's data.
 * The using job must set $organizationId in its constructor (from trusted server data).
 */
trait TenantAware
{
    public int $organizationId;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithTenantContext($this->organizationId)];
    }
}
