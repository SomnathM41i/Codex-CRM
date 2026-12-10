import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import type { AccountKind } from '@/types';

export type UsePermissionsReturn = {
    kind: AccountKind | null;
    /** True when the user holds the organization permission. */
    can: (permission: string) => boolean;
    /** True when the user holds at least one of the organization permissions. */
    canAny: (permissions: string[]) => boolean;
    /** True when the (platform) user holds the platform ability. */
    canPlatform: (ability: string) => boolean;
};

/**
 * UI-only permission checks (hide what a user cannot use).
 * The server enforces every permission independently.
 */
export function usePermissions(): UsePermissionsReturn {
    const { auth } = usePage().props;

    return useMemo(() => {
        const permissions = new Set(auth?.permissions ?? []);
        const abilities = new Set(auth?.platformAbilities ?? []);

        return {
            kind: auth?.kind ?? null,
            can: (permission) => permissions.has(permission),
            canAny: (list) =>
                list.some((permission) => permissions.has(permission)),
            canPlatform: (ability) => abilities.has(ability),
        };
    }, [auth]);
}
