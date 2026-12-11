<?php

namespace App\Support\Permissions;

use App\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Platform-level abilities (Codex staff). Implemented as Laravel Gates on users.platform_role,
 * deliberately OUTSIDE Spatie, so no organization role can ever be granted one
 * (PROJECT_ARCHITECTURE.md §7).
 */
final class PlatformAbility
{
    public const MANAGE_ORGANIZATIONS = 'platform.organizations.manage';

    public const MANAGE_BUSINESS_TYPES = 'platform.business_types.manage';

    public const VIEW_STATS = 'platform.stats.view';

    public const SUPPORT_ACCESS = 'platform.support.access';

    public const VIEW_AUDIT = 'platform.audit.view';

    /** Which platform roles hold each ability. */
    private const MATRIX = [
        self::MANAGE_ORGANIZATIONS => [PlatformRole::SuperAdmin],
        self::MANAGE_BUSINESS_TYPES => [PlatformRole::SuperAdmin],
        self::VIEW_STATS => [PlatformRole::SuperAdmin],
        self::SUPPORT_ACCESS => [PlatformRole::SuperAdmin],
        self::VIEW_AUDIT => [PlatformRole::SuperAdmin],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::MATRIX);
    }

    public static function register(): void
    {
        foreach (self::MATRIX as $ability => $roles) {
            Gate::define($ability, fn (User $user): bool => $user->isActive()
                && $user->platform_role !== null
                && in_array($user->platform_role, $roles, true));
        }
    }
}
