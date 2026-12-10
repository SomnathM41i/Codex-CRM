import { Head, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type VisibilityScope = 'organization' | 'team' | 'own' | 'none';

type Props = {
    leadSummary: {
        scope: VisibilityScope;
        total: number;
        byState: { state: string; label: string; total: number }[];
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
    },
];

const scopeText: Record<
    VisibilityScope,
    { title: string; description: string }
> = {
    organization: {
        title: 'Leads in your organization',
        description: 'You can see every lead of the organization.',
    },
    team: {
        title: 'Leads of your teams',
        description:
            'Leads your sales teams handle or have handled, and leads allocated to you.',
    },
    own: {
        title: 'Your active leads',
        description:
            'Leads currently assigned to you. Access ends when an assignment expires.',
    },
    none: {
        title: 'No lead access',
        description:
            'Your role does not include lead access. Contact your administrator.',
    },
};

export default function Dashboard({ leadSummary }: Props) {
    const { auth, organization } = usePage().props;
    const text = scopeText[leadSummary.scope];
    const states = leadSummary.byState.filter((state) => state.total > 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        Welcome, {auth.user.name}
                    </h1>
                    {auth.roles.map((role) => (
                        <Badge key={role} variant="secondary">
                            {role}
                        </Badge>
                    ))}
                </div>
                {organization && (
                    <p className="text-sm text-muted-foreground">
                        {organization.name} · times shown in{' '}
                        {organization.timezone}
                    </p>
                )}

                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardDescription>{text.title}</CardDescription>
                            <CardTitle className="text-3xl tabular-nums">
                                {leadSummary.total.toLocaleString()}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            {text.description}
                        </CardContent>
                    </Card>

                    {states.length > 0 && (
                        <Card className="md:col-span-2">
                            <CardHeader>
                                <CardDescription>
                                    By assignment state
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                                    {states.map((state) => (
                                        <div key={state.state}>
                                            <dt className="text-sm text-muted-foreground">
                                                {state.label}
                                            </dt>
                                            <dd className="text-lg font-medium tabular-nums">
                                                {state.total.toLocaleString()}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
