import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { AccountKind } from './auth';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Shown only to this kind of account. */
    kind?: AccountKind;
    /** Shown when the user holds ANY of these organization permissions. */
    permissions?: string[];
    /** Shown when the user holds this platform ability. */
    platformAbility?: string;
};
