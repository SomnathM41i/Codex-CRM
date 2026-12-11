import { Head, Link, router, usePage } from '@inertiajs/react';
import FollowupController from '@/actions/App/Http/Controllers/Organization/FollowupController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import { FollowupActions } from '@/components/communications/followup-dialogs';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { FollowupListItem, FollowupTab, Paginated } from '@/types';

type Props = {
    followups: Paginated<FollowupListItem>;
    tab: FollowupTab;
    who: 'mine' | 'all';
    counts: Partial<Record<FollowupTab, number>>;
    canSeeOthers: boolean;
    canSeeParked: boolean;
};

const EMPTY: Record<FollowupTab, string> = {
    overdue: 'Nothing overdue. Well done.',
    today: 'Nothing else due today.',
    upcoming: 'No upcoming follow-ups.',
    parked: 'No follow-ups are waiting on leads in your review queue.',
};

export default function FollowupsIndex({
    followups,
    tab,
    who,
    counts,
    canSeeOthers,
    canSeeParked,
}: Props) {
    const { organization } = usePage().props;
    const tz = organization?.timezone;

    const visit = (next: { tab?: string; who?: string }) =>
        router.get(
            FollowupController.index().url,
            { tab, who: who === 'all' ? 'all' : undefined, ...next },
            { preserveScroll: true, replace: true },
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Follow-ups', href: FollowupController.index() },
            ]}
        >
            <Head title="Follow-ups" />
            <PageBody>
                <PageHeader
                    title="Follow-ups"
                    description="Scheduled call-backs on the leads you can see. Follow-ups move with the lead when it is reassigned."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={tab}
                        onValueChange={(value) =>
                            value && visit({ tab: value })
                        }
                    >
                        <ToggleGroupItem value="overdue">
                            Overdue ({counts.overdue ?? 0})
                        </ToggleGroupItem>
                        <ToggleGroupItem value="today">
                            Today ({counts.today ?? 0})
                        </ToggleGroupItem>
                        <ToggleGroupItem value="upcoming">
                            Upcoming ({counts.upcoming ?? 0})
                        </ToggleGroupItem>
                        {canSeeParked && (
                            <ToggleGroupItem value="parked">
                                Waiting for review ({counts.parked ?? 0})
                            </ToggleGroupItem>
                        )}
                    </ToggleGroup>
                    {canSeeOthers && tab !== 'parked' && (
                        <NativeSelect
                            className="w-48"
                            aria-label="Whose follow-ups"
                            value={who}
                            onChange={(e) => visit({ who: e.target.value })}
                        >
                            <option value="mine">Mine</option>
                            <option value="all">Everyone I can see</option>
                        </NativeSelect>
                    )}
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>When</TableHead>
                            <TableHead>Lead</TableHead>
                            <TableHead>What to do</TableHead>
                            <TableHead>For</TableHead>
                            <TableHead className="text-right">
                                Actions
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <tbody>
                        {followups.data.length === 0 && (
                            <TableEmpty colSpan={5}>{EMPTY[tab]}</TableEmpty>
                        )}
                        {followups.data.map((f) => (
                            <TableRow key={f.id}>
                                <TableCell className="whitespace-nowrap">
                                    {formatDateTime(f.scheduled_at, tz)}
                                    {f.overdue && (
                                        <Badge
                                            variant="destructive"
                                            className="ml-2"
                                        >
                                            Overdue
                                        </Badge>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {f.lead.id !== null ? (
                                        <Link
                                            href={LeadController.show(
                                                f.lead.id,
                                            )}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {f.lead.name}
                                        </Link>
                                    ) : (
                                        '—'
                                    )}
                                    <div className="text-xs text-muted-foreground">
                                        {f.lead.mobile}
                                        {tab === 'parked' && f.lead.state
                                            ? ` · ${f.lead.state}`
                                            : ''}
                                    </div>
                                </TableCell>
                                <TableCell className="max-w-xs">
                                    <span className="line-clamp-2 break-words">
                                        {f.notes ?? '—'}
                                    </span>
                                </TableCell>
                                <TableCell>{f.assigned_to ?? '—'}</TableCell>
                                <TableCell className="text-right">
                                    {f.can_act && (
                                        <div className="flex justify-end">
                                            <FollowupActions
                                                followup={f}
                                                timeZone={tz}
                                            />
                                        </div>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={followups} />
            </PageBody>
        </AppLayout>
    );
}
