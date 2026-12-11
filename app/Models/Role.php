<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Organization-scoped role (Spatie teams mode; team key = organization_id).
 * System roles (Client Admin, Sales Manager, Telecaller) are seeded per organization
 * and cannot be deleted.
 *
 * IMPORTANT: Role deliberately has NO global organization scope. Spatie caches every
 * permission together with ALL its roles; a tenant scope here would poison that cache
 * for other organizations. Tenant safety for roles is enforced instead by:
 *  - always querying roles with forOrganization() / systemRole() (never Role::all()),
 *  - User::getStoredRole(), which refuses to assign or check another organization's role,
 *  - Spatie's own organization_id filter on the model_has_roles pivot.
 *
 * Columns added by the (config-driven) Spatie migration:
 *
 * @property int|null $organization_id
 * @property bool $is_system
 * @property string|null $system_key
 * @property string|null $description
 */
class Role extends SpatieRole
{
    public const CLIENT_ADMIN = 'client_admin';

    public const SALES_MANAGER = 'sales_manager';

    public const TELECALLER = 'telecaller';

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    /** @param  Builder<Role>  $query */
    public function scopeForOrganization(Builder $query, Organization|int $organization): void
    {
        $query->where($this->qualifyColumn('organization_id'), $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /** One of an organization's system roles (Role::CLIENT_ADMIN, …). */
    public static function systemRole(Organization|int $organization, string $systemKey): self
    {
        return static::query()->forOrganization($organization)->where('system_key', $systemKey)->firstOrFail();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
