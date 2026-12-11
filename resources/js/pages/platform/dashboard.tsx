import { Head, Link } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Platform/OrganizationController';
import SupportSessionController from '@/actions/App/Http/Controllers/Platform/SupportSessionController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes/platform';
import type { BreadcrumbItem } from '@/types';

type OrganizationRow = {
    id: number;
    name: string;
    code: string;
    status: 'active' | 'suspended' | 'terminated';
    business_type: string;
    active_users: number;
    leads: number;
    created_at: string;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    totals: {
        organizations: number;
        active_organizations: number;
        active_users: number;
        leads: number;
    };
    organizations: Paginated<OrganizationRow>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Organizations', href: dashboard() },
];

const statusVariant = {
    active: 'default',
    suspended: 'destructive',
    terminated: 'outline',
} as const;

export default function PlatformDashboard({ totals, organizations }: Props) {
    const { canPlatform } = usePermissions();
    const stats = [
        { label: 'Organizations', value: totals.organizations },
        { label: 'Active organizations', value: totals.active_organizations },
        { label: 'Active users', value: totals.active_users },
        { label: 'Leads', value: totals.leads },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Organizations" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">Organizations</h1>
                        <p className="text-sm text-muted-foreground">
                            Counts only. Customer records are not visible from
                            the platform area.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={OrganizationController.create()}>
                            New organization
                        </Link>
                    </Button>
                </div>

                <div className="grid auto-rows-min gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {stats.map((stat) => (
                        <Card key={stat.label}>
                            <CardHeader>
                                <CardDescription>{stat.label}</CardDescription>
                                <CardTitle className="text-3xl tabular-nums">
                                    {stat.value.toLocaleString()}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Organization
                                </th>
                                <th className="px-4 py-2 font-medium">Code</th>
                                <th className="px-4 py-2 font-medium">
                                    Business type
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Active users
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Leads
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {organizations.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        No organizations yet.
                                    </td>
                                </tr>
                            )}
                            {organizations.data.map((org) => (
                                <tr key={org.id} className="border-t">
                                    <td className="px-4 py-2 font-medium">
                                        <Link
                                            href={OrganizationController.edit(
                                                org.id,
                                            )}
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {org.name}
                                        </Link>
                                        {canPlatform(
                                            'platform.support.access',
                                        ) && (
                                            <Link
                                                href={SupportSessionController.index(
                                                    {
                                                        query: {
                                                            organization:
                                                                org.id,
                                                        },
                                                    },
                                                )}
                                                className="ml-2 text-xs font-normal text-muted-foreground underline-offset-4 hover:underline"
                                            >
                                                Support access
                                            </Link>
                                        )}
                                    </td>
                                    <td className="px-4 py-2 font-mono text-xs">
                                        {org.code}
                                    </td>
                                    <td className="px-4 py-2">
                                        {org.business_type}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={statusVariant[org.status]}
                                        >
                                            {org.status}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {org.active_users.toLocaleString()}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {org.leads.toLocaleString()}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {organizations.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Page {organizations.current_page} of{' '}
                            {organizations.last_page}
                        </span>
                        <div className="flex gap-4">
                            {organizations.prev_page_url && (
                                <Link href={organizations.prev_page_url}>
                                    Previous
                                </Link>
                            )}
                            {organizations.next_page_url && (
                                <Link href={organizations.next_page_url}>
                                    Next
                                </Link>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
