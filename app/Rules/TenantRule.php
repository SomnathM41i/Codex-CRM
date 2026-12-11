<?php

namespace App\Rules;

use App\Support\Tenancy\Exceptions\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Tenant-aware replacements for Laravel's `exists:` and `unique:` rules.
 * Plain exists/unique rules must NOT be used on tenant tables: they would accept
 * another organization's IDs (e.g. assigning a lead to another organization's user).
 */
final class TenantRule
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        $organizationId = app(TenantContext::class)->id();

        return (new Exists($table, $column))->where(function ($query) use ($table, $organizationId) {
            $organizationId === null
                ? $query->whereRaw('1 = 0')
                : $query->where("{$table}.organization_id", $organizationId);
        });
    }

    /**
     * Without a tenant context a uniqueness check cannot be answered safely (it would pass
     * vacuously), so it refuses to run instead.
     */
    public static function unique(string $table, string $column = 'NULL'): Unique
    {
        $organizationId = app(TenantContext::class)->id()
            ?? throw new MissingTenantContextException("Cannot validate uniqueness on {$table} without an organization context.");

        return (new Unique($table, $column))->where("{$table}.organization_id", $organizationId);
    }
}
