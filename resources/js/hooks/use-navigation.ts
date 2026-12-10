import { Building2, LayoutGrid } from 'lucide-react';
import { useMemo } from 'react';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import { dashboard as platformDashboard } from '@/routes/platform';
import type { NavItem } from '@/types';

/**
 * Every navigation entry of the application, with who may see it.
 * Screens of later phases are added here with their permissions.
 */
const navigation: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
        kind: 'organization',
    },
    {
        title: 'Organizations',
        href: platformDashboard(),
        icon: Building2,
        kind: 'platform',
        platformAbility: 'platform.stats.view',
    },
];

/** The navigation entries the current user is allowed to see. */
export function useNavigation(): NavItem[] {
    const { kind, canAny, canPlatform } = usePermissions();

    return useMemo(
        () =>
            navigation.filter(
                (item) =>
                    (item.kind === undefined || item.kind === kind) &&
                    (item.permissions === undefined ||
                        canAny(item.permissions)) &&
                    (item.platformAbility === undefined ||
                        canPlatform(item.platformAbility)),
            ),
        [kind, canAny, canPlatform],
    );
}

/** Where the logo links to: the user's own home screen. */
export function useHomeHref(): NavItem['href'] {
    const { kind } = usePermissions();

    return kind === 'platform' ? platformDashboard() : dashboard();
}
