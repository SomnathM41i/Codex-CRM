import { Head, Link, usePage } from '@inertiajs/react';
import CorrectionController from '@/actions/App/Http/Controllers/Organization/CorrectionController';
import FollowupController from '@/actions/App/Http/Controllers/Organization/FollowupController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import ReportController from '@/actions/App/Http/Controllers/Organization/ReportController';
import ReviewController from '@/actions/App/Http/Controllers/Organization/ReviewController';
import { PerformanceTable } from '@/components/reports/performance-table';
import { percent, StatTile, talkTime } from '@/components/reports/stat-tile';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type {
    BreadcrumbItem,
    PerformanceMetrics,
    PerformanceRow,
    ReportLevel,
} from '@/types';

type VisibilityScope = 'organization' | 'team' | 'own' | 'none';

type Props = {
    leadSummary: {
        scope: VisibilityScope;
        total: number;
        byState: { state: string; label: string; total: number }[];
    };
    work: {
        activeLeads: number;
        expiringSoon: number;
        expiringHours: number;
        overdue: number;
        dueToday: number;
        today: {
            calls: number;
            connected: number;
            talk_seconds: number;
            followups_done: number;
        };
        month: { converted: number; calls: number; assigned: number };
    } | null;
    team: {
        level: 'organization' | 'team';
        today: PerformanceMetrics;
        month: PerformanceMetrics;
        newLeads: number;
        leaders: PerformanceRow[];
    } | null;
    queues: { reviews: number | null; corrections: number | null };
    reportLevel: ReportLevel;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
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

export default function Dashboard({
    leadSummary,
    work,
    team,
    queues,
    reportLevel,
}: Props) {
    const { auth, organization } = usePage().props;
    const text = scopeText[leadSummary.scope];
    const states = leadSummary.byState.filter((state) => state.total > 0);
    const waiting = [
        queues.reviews !== null && {
            label: 'Leads waiting for review',
            total: queues.reviews,
            href: ReviewController.index(),
        },
        queues.corrections !== null && {
            label: 'Correction requests',
            total: queues.corrections,
            href: CorrectionController.index(),
        },
    ].filter((item) => item !== false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-6">
                <div className="space-y-1">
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
                            {organization.name} · days and times in{' '}
                            {organization.timezone}
                        </p>
                    )}
                </div>

                {work && (
                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">Your work</h2>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatTile
                                label="Leads assigned to you"
                                value={
                                    <Link href={LeadController.index()}>
                                        {work.activeLeads.toLocaleString()}
                                    </Link>
                                }
                                hint={
                                    work.expiringSoon > 0
                                        ? `${work.expiringSoon} expire within ${work.expiringHours} hours`
                                        : 'None expiring soon'
                                }
                            />
                            <StatTile
                                label="Follow-ups overdue"
                                value={
                                    <Link
                                        href={FollowupController.index({
                                            query: { tab: 'overdue' },
                                        })}
                                    >
                                        {work.overdue.toLocaleString()}
                                    </Link>
                                }
                                hint={`${work.dueToday} more due today`}
                            />
                            <StatTile
                                label="Your calls today"
                                value={work.today.calls.toLocaleString()}
                                hint={`${work.today.connected} connected · ${talkTime(work.today.talk_seconds)} talk time`}
                            />
                            <StatTile
                                label="Converted this month"
                                value={work.month.converted.toLocaleString()}
                                hint={`${work.month.calls.toLocaleString()} calls · ${work.month.assigned.toLocaleString()} leads received`}
                            />
                        </div>
                    </section>
                )}

                {team && (
                    <section className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold">
                                {team.level === 'organization'
                                    ? 'Organization'
                                    : 'Your teams'}
                            </h2>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={ReportController.index()}>
                                    Open reports
                                </Link>
                            </Button>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatTile
                                label="Calls today"
                                value={team.today.calls.toLocaleString()}
                                hint={`${percent(team.today.connected, team.today.calls)} connected · ${talkTime(team.today.talk_seconds)} talk time`}
                            />
                            <StatTile
                                label="Follow-ups overdue now"
                                value={team.today.overdue.toLocaleString()}
                                hint={`${team.today.followups_done} done today`}
                            />
                            <StatTile
                                label="Converted this month"
                                value={team.month.converted.toLocaleString()}
                                hint={`${team.month.lost} lost · win rate ${percent(team.month.converted, team.month.converted + team.month.lost)}`}
                            />
                            <StatTile
                                label="New leads this month"
                                value={team.newLeads.toLocaleString()}
                                hint={`${team.month.assigned.toLocaleString()} assignments to telecallers`}
                            />
                        </div>
                        <Card>
                            <CardHeader>
                                <CardTitle>Most active this month</CardTitle>
                                <CardDescription>
                                    By conversions, then calls.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <PerformanceTable
                                    rows={team.leaders}
                                    compact
                                    empty="No calls, follow-ups or conversions yet this month."
                                />
                            </CardContent>
                        </Card>
                    </section>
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

                    {waiting.map((item) => (
                        <Card key={item.label}>
                            <CardHeader>
                                <CardDescription>{item.label}</CardDescription>
                                <CardTitle className="text-3xl tabular-nums">
                                    {item.total.toLocaleString()}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={item.href}>Open</Link>
                                </Button>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {!work && !team && reportLevel === 'own' && (
                    <p className="text-sm text-muted-foreground">
                        Your own numbers are on the{' '}
                        <Link
                            className="underline"
                            href={ReportController.index()}
                        >
                            Reports
                        </Link>{' '}
                        page.
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
