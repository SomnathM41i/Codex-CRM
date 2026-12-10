<?php

namespace App\Support\Tenancy;

use App\Models\Organization;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * The single source of truth for "which organization is this code acting for".
 *
 * - Set from the authenticated user by the ResolveTenant middleware (never from request input).
 * - Restored inside queued jobs by the WithTenantContext job middleware.
 * - OrganizationScope reads it; with no context and no bypass, tenant queries return NO rows.
 * - Also keeps Spatie's permission "team" id (= organization id) in sync.
 */
final class TenantContext
{
    private ?int $organizationId = null;

    private bool $bypassed = false;

    private bool $readOnly = false;

    private ?int $supportSessionId = null;

    public function __construct(private readonly PermissionRegistrar $permissions) {}

    public function set(Organization|int $organization, bool $readOnly = false, ?int $supportSessionId = null): void
    {
        $this->organizationId = $organization instanceof Organization ? $organization->getKey() : $organization;
        $this->bypassed = false;
        $this->readOnly = $readOnly;
        $this->supportSessionId = $supportSessionId;
        $this->permissions->setPermissionsTeamId($this->organizationId);
    }

    public function clear(): void
    {
        $this->organizationId = null;
        $this->bypassed = false;
        $this->readOnly = false;
        $this->supportSessionId = null;
        $this->permissions->setPermissionsTeamId(null);
    }

    public function id(): ?int
    {
        return $this->organizationId;
    }

    public function hasTenant(): bool
    {
        return $this->organizationId !== null;
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function supportSessionId(): ?int
    {
        return $this->supportSessionId;
    }

    /**
     * Run a callback as the given organization, then restore the previous context.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Organization|int $organization, Closure $callback, bool $readOnly = false): mixed
    {
        $previous = $this->snapshot();

        try {
            $this->set($organization, $readOnly);

            return $callback();
        } finally {
            $this->restore($previous);
        }
    }

    /**
     * Run a callback with tenant scoping switched OFF (all organizations visible).
     * Only for platform-level aggregates and system sweeps (e.g. the expiry scheduler,
     * which then processes each organization explicitly). Never for user-facing tenant pages.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runWithoutTenant(Closure $callback): mixed
    {
        $previous = $this->snapshot();

        try {
            $this->organizationId = null;
            $this->bypassed = true;
            $this->readOnly = false;
            $this->supportSessionId = null;
            $this->permissions->setPermissionsTeamId(null);

            return $callback();
        } finally {
            $this->restore($previous);
        }
    }

    /** @return array{0: ?int, 1: bool, 2: bool, 3: ?int} */
    private function snapshot(): array
    {
        return [$this->organizationId, $this->bypassed, $this->readOnly, $this->supportSessionId];
    }

    /** @param  array{0: ?int, 1: bool, 2: bool, 3: ?int}  $state */
    private function restore(array $state): void
    {
        [$this->organizationId, $this->bypassed, $this->readOnly, $this->supportSessionId] = $state;
        $this->permissions->setPermissionsTeamId($this->organizationId);
    }
}
