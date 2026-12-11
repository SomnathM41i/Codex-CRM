<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Support\Tenancy\Exceptions\MissingTenantContextException;
use App\Support\Tenancy\Exceptions\ReadOnlyTenantContextException;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every model that holds organization data.
 *
 * - Adds the strict OrganizationScope (fail-closed).
 * - Fills organization_id from the tenant context on create; refuses to create without one.
 * - Refuses to write into a different organization than the current context.
 * - organization_id is immutable after creation.
 * - Refuses any write during a read-only (support) context.
 *
 * @mixin Model
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope(strict: true));

        static::creating(function (Model $model): void {
            $tenant = app(TenantContext::class);
            self::guardReadOnly($tenant);

            if ($model->getAttribute('organization_id') === null) {
                if (! $tenant->hasTenant()) {
                    throw new MissingTenantContextException(sprintf(
                        'Cannot create %s without an organization context.', $model::class
                    ));
                }

                $model->setAttribute('organization_id', $tenant->id());

                return;
            }

            if ($tenant->hasTenant() && (int) $model->getAttribute('organization_id') !== $tenant->id()) {
                throw new TenantMismatchException(sprintf(
                    'Cannot create %s for organization %s while acting for organization %s.',
                    $model::class, $model->getAttribute('organization_id'), $tenant->id()
                ));
            }

            if (! $tenant->hasTenant() && ! $tenant->isBypassed()) {
                throw new MissingTenantContextException(sprintf(
                    'Cannot create %s without an organization context.', $model::class
                ));
            }
        });

        static::updating(function (Model $model): void {
            self::guardReadOnly(app(TenantContext::class));

            if ($model->isDirty('organization_id')) {
                throw new TenantMismatchException(sprintf(
                    'organization_id of %s cannot be changed.', $model::class
                ));
            }
        });

        static::deleting(function (Model $model): void {
            self::guardReadOnly(app(TenantContext::class));
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    private static function guardReadOnly(TenantContext $tenant): void
    {
        if ($tenant->isReadOnly()) {
            throw new ReadOnlyTenantContextException('Organization data is read-only in this session.');
        }
    }
}
