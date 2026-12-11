import {
    BarChart3,
    Building2,
    FileDown,
    ArrowRightLeft,
    CalendarClock,
    Inbox,
    Contact,
    FilePen,
    FileUp,
    History,
    LifeBuoy,
    LayoutGrid,
    ListChecks,
    Settings2,
    ShieldCheck,
    SlidersHorizontal,
    Users,
    UsersRound,
} from 'lucide-react';
import { useMemo } from 'react';
import AssignmentController from '@/actions/App/Http/Controllers/Organization/AssignmentController';
import AuditLogController from '@/actions/App/Http/Controllers/Organization/AuditLogController';
import CorrectionController from '@/actions/App/Http/Controllers/Organization/CorrectionController';
import CustomFieldController from '@/actions/App/Http/Controllers/Organization/CustomFieldController';
import ExportController from '@/actions/App/Http/Controllers/Organization/ExportController';
import FollowupController from '@/actions/App/Http/Controllers/Organization/FollowupController';
import ImportController from '@/actions/App/Http/Controllers/Organization/ImportController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import LeadSettingsController from '@/actions/App/Http/Controllers/Organization/LeadSettingsController';
import OrganizationSettingsController from '@/actions/App/Http/Controllers/Organization/OrganizationSettingsController';
import ReportController from '@/actions/App/Http/Controllers/Organization/ReportController';
import ReviewController from '@/actions/App/Http/Controllers/Organization/ReviewController';
import RoleController from '@/actions/App/Http/Controllers/Organization/RoleController';
import TeamController from '@/actions/App/Http/Controllers/Organization/TeamController';
import UserController from '@/actions/App/Http/Controllers/Organization/UserController';
import SupportSessionController from '@/actions/App/Http/Controllers/Platform/SupportSessionController';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import { dashboard as platformDashboard } from '@/routes/platform';
import type { NavItem } from '@/types';

/**
 * Every navigation entry of the application, with who may see it. The permissions mirror the
 * route middleware; the server enforces them regardless of what the menu shows.
 */
const navigation: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
        kind: 'organization',
    },
    {
        title: 'Leads',
        href: LeadController.index(),
        icon: Contact,
        kind: 'organization',
        permissions: ['leads.view.all', 'leads.view.team', 'leads.work'],
    },
    {
        title: 'Follow-ups',
        href: FollowupController.index(),
        icon: CalendarClock,
        kind: 'organization',
        permissions: ['leads.view.all', 'leads.view.team', 'leads.work'],
    },
    {
        title: 'Assign leads',
        href: AssignmentController.index(),
        icon: ArrowRightLeft,
        kind: 'organization',
        permissions: ['assignments.manage.all', 'assignments.manage.team'],
    },
    {
        title: 'Review queue',
        href: ReviewController.index(),
        icon: Inbox,
        kind: 'organization',
        permissions: ['reviews.manage.all', 'reviews.manage.team'],
    },
    {
        title: 'Corrections',
        href: CorrectionController.index(),
        icon: FilePen,
        kind: 'organization',
        permissions: ['corrections.review'],
    },
    {
        title: 'Reports',
        href: ReportController.index(),
        icon: BarChart3,
        kind: 'organization',
        permissions: ['reports.organization', 'reports.team', 'reports.own'],
    },
    {
        title: 'Exports',
        href: ExportController.index(),
        icon: FileDown,
        kind: 'organization',
        permissions: ['exports.organization', 'exports.team'],
    },
    {
        title: 'Imports',
        href: ImportController.index(),
        icon: FileUp,
        kind: 'organization',
        permissions: ['imports.view', 'imports.create'],
    },
    {
        title: 'Users',
        href: UserController.index(),
        icon: Users,
        kind: 'organization',
        permissions: ['users.view', 'users.manage'],
    },
    {
        title: 'Sales teams',
        href: TeamController.index(),
        icon: UsersRound,
        kind: 'organization',
        permissions: ['teams.view', 'teams.manage'],
    },
    {
        title: 'Roles',
        href: RoleController.index(),
        icon: ShieldCheck,
        kind: 'organization',
        permissions: ['roles.manage'],
    },
    {
        title: 'Lead settings',
        href: LeadSettingsController.index(),
        icon: ListChecks,
        kind: 'organization',
        permissions: ['lead_config.manage'],
    },
    {
        title: 'Custom fields',
        href: CustomFieldController.index(),
        icon: SlidersHorizontal,
        kind: 'organization',
        permissions: ['custom_fields.manage'],
    },
    {
        title: 'Organization settings',
        href: OrganizationSettingsController.edit(),
        icon: Settings2,
        kind: 'organization',
        permissions: ['organization.settings.manage'],
    },
    {
        title: 'Audit log',
        href: AuditLogController.index(),
        icon: History,
        kind: 'organization',
        permissions: ['audit.view'],
    },
    {
        title: 'Organizations',
        href: platformDashboard(),
        icon: Building2,
        kind: 'platform',
        platformAbility: 'platform.stats.view',
    },
    {
        title: 'Support access',
        href: SupportSessionController.index(),
        icon: LifeBuoy,
        kind: 'platform',
        platformAbility: 'platform.support.access',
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
