import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import ReportController from '@/actions/App/Http/Controllers/Organization/ReportController';
import { PageBody, PageHeader } from '@/components/page-header';
import { BarList } from '@/components/reports/bar-list';
import { PerformanceTable } from '@/components/reports/performance-table';
import { percent, StatTile, talkTime } from '@/components/reports/stat-tile';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import type { PerformanceReport, PipelineReport, ReportLevel } from '@/types';

type Props = {
    period: { from: string; to: string; clamped: boolean; maxDays: number };
    level: ReportLevel;
    team: number | null;
    teams: { id: number; name: string }[];
    performance: PerformanceReport;
    pipeline: PipelineReport | null;
    canExport: boolean;
};

const LEVEL_TEXT: Record<ReportLevel, string> = {
    organization: 'Everyone in the organization.',
    team: 'Work done for the sales teams you manage.',
    own: 'Your own work.',
    none: '',
};

export default function ReportsIndex({
    period,
    level,
    team,
    teams,
    performance,
    pipeline,
    canExport,
}: Props) {
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);
    const totals = performance.totals;
    const query = {
        from: period.from,
        to: period.to,
        team: team ?? undefined,
    };

    const visit = (next: Partial<{ from: string; to: string; team: string }>) =>
        router.get(
            ReportController.index().url,
            { ...query, ...next },
            { preserveScroll: true, replace: true },
        );

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Reports', href: ReportController.index() }]}
        >
            <Head title="Reports" />
            <PageBody>
                <PageHeader
                    title="Reports"
                    description={`${LEVEL_TEXT[level]} Days follow your organization's timezone.`}
                    actions={
                        canExport && (
                            <Button variant="outline" asChild>
                                <a
                                    href={
                                        ReportController.export({ query }).url
                                    }
                                >
                                    <Download /> Download CSV
                                </a>
                            </Button>
                        )
                    }
                />

                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit({ from, to });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="from">From</Label>
                        <Input
                            id="from"
                            type="date"
                            value={from}
                            max={to}
                            onChange={(e) => setFrom(e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="to">To</Label>
                        <Input
                            id="to"
                            type="date"
                            value={to}
                            min={from}
                            onChange={(e) => setTo(e.target.value)}
                        />
                    </div>
                    <Button type="submit" variant="secondary">
                        Show
                    </Button>
                    {teams.length > 0 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="team">Team</Label>
                            <NativeSelect
                                id="team"
                                className="w-52"
                                value={team ?? ''}
                                onChange={(e) =>
                                    visit({ team: e.target.value })
                                }
                            >
                                <option value="">
                                    {level === 'organization'
                                        ? 'All teams'
                                        : 'All my teams'}
                                </option>
                                {teams.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                </form>
                {period.clamped && (
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        A report covers at most {period.maxDays} days, so the
                        start date was moved to {period.from}.
                    </p>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        label="Calls"
                        value={totals.calls.toLocaleString()}
                        hint={`${totals.connected.toLocaleString()} connected (${percent(totals.connected, totals.calls)}) · ${talkTime(totals.talk_seconds)} talk time`}
                    />
                    <StatTile
                        label="Follow-ups done"
                        value={totals.followups_done.toLocaleString()}
                        hint={`${totals.overdue.toLocaleString()} overdue right now`}
                    />
                    <StatTile
                        label="Converted"
                        value={totals.converted.toLocaleString()}
                        hint={`${totals.lost.toLocaleString()} lost · win rate ${percent(totals.converted, totals.converted + totals.lost)}`}
                    />
                    <StatTile
                        label="Leads assigned to telecallers"
                        value={totals.assigned.toLocaleString()}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Work per person</CardTitle>
                        <CardDescription>
                            Conversions count for the telecaller who held the
                            lead when it was closed. "Overdue now" is the
                            current count, not limited to the period.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <PerformanceTable
                            rows={performance.rows}
                            totals={performance.totals}
                        />
                    </CardContent>
                </Card>

                {pipeline && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatTile
                                label="New leads in this period"
                                value={pipeline.total.toLocaleString()}
                            />
                            <StatTile
                                label="Still open"
                                value={pipeline.stages.open.toLocaleString()}
                                hint={percent(
                                    pipeline.stages.open,
                                    pipeline.total,
                                )}
                            />
                            <StatTile
                                label="Converted"
                                value={pipeline.stages.won.toLocaleString()}
                                hint={percent(
                                    pipeline.stages.won,
                                    pipeline.total,
                                )}
                            />
                            <StatTile
                                label="Lost"
                                value={pipeline.stages.lost.toLocaleString()}
                                hint={percent(
                                    pipeline.stages.lost,
                                    pipeline.total,
                                )}
                            />
                        </div>
                        <div className="grid gap-4 lg:grid-cols-3">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        New leads by current status
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <BarList
                                        items={pipeline.statuses.map((s) => ({
                                            key: s.id,
                                            label: s.name,
                                            total: s.total,
                                            dot: s.color,
                                        }))}
                                    />
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader>
                                    <CardTitle>New leads by source</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <BarList
                                        items={pipeline.sources.map((s) => ({
                                            key: s.id,
                                            label: s.name,
                                            total: s.total,
                                        }))}
                                    />
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        New leads by temperature
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <BarList
                                        items={pipeline.temperatures.map(
                                            (t) => ({
                                                key: t.key,
                                                label: t.label,
                                                total: t.total,
                                            }),
                                        )}
                                    />
                                </CardContent>
                            </Card>
                        </div>
                    </>
                )}
            </PageBody>
        </AppLayout>
    );
}
