<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts queries to the current organization.
 *
 * Strict (default, all tenant data): with no tenant context and no explicit bypass the
 * query matches NO rows — a missing context hides data instead of leaking it.
 *
 * Lenient (users, roles only): with no tenant context nothing is filtered, because login
 * and Spatie's own lookups must work before a tenant is known. Once a tenant is set,
 * lenient scopes filter exactly like strict ones.
 */
class OrganizationScope implements Scope
{
    public function __construct(private readonly bool $strict = true) {}

    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);

        if ($tenant->isBypassed()) {
            return;
        }

        if ($tenant->hasTenant()) {
            $builder->where($model->qualifyColumn('organization_id'), $tenant->id());

            return;
        }

        if ($this->strict) {
            $builder->whereRaw('1 = 0');
        }
    }
}
