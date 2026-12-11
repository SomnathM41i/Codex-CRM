import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import ExportController from '@/actions/App/Http/Controllers/Organization/ExportController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { ExportItem, ExportStatus, Paginated } from '@/types';

type Props = {
    exports: Paginated<ExportItem>;
    who: 'mine' | 'all';
    canSeeAll: boolean;
    scope: 'organization' | 'team';
    expiresHours: number;
    waiting: boolean;
};

const TYPES: Record<string, string> = {
    leads: 'Leads',
    performance_report: 'Performance report',
};

const STATUS: Record<
    ExportStatus,
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    pending: { label: 'Waiting', variant: 'secondary' },
    processing: { label: 'Preparing', variant: 'secondary' },
    completed: { label: 'Ready', variant: 'default' },
    failed: { label: 'Failed', variant: 'destructive' },
    expired: { label: 'Expired', variant: 'outline' },
};

function size(bytes: number | null): string {
    if (bytes === null) {
        return '';
    }

    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export default function ExportsIndex({
    exports,
    who,
    canSeeAll,
    scope,
    expiresHours,
    waiting,
}: Props) {
    const { organization } = usePage().props;
    const tz = organization?.timezone;
    const { start, stop } = usePoll(
        3000,
        { only: ['exports', 'waiting'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (waiting) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [waiting, start, stop]);

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Exports', href: ExportController.index() }]}
        >
            <Head title="Exports" />
            <PageBody>
                <PageHeader
                    title="Exports"
                    description={`Export leads from the Leads page with its Export button${scope === 'team' ? ' (limited to your teams)' : ''}. Files can be downloaded by the person who asked for them for ${expiresHours} hours, then they are deleted. Every export and download is recorded.`}
                />

                {canSeeAll && (
                    <NativeSelect
                        className="w-56"
                        aria-label="Whose exports"
                        value={who}
                        onChange={(e) =>
                            router.get(
                                ExportController.index().url,
                                {
                                    who:
                                        e.target.value === 'all'
                                            ? 'all'
                                            : undefined,
                                },
                                { replace: true },
                            )
                        }
                    >
                        <option value="mine">My exports</option>
                        <option value="all">Everyone's exports</option>
                    </NativeSelect>
                )}

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Requested</TableHead>
                            <TableHead>What</TableHead>
                            {who === 'all' && <TableHead>By</TableHead>}
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Rows</TableHead>
                            <TableHead>Available until</TableHead>
                            <TableHead className="text-right">File</TableHead>
                        </TableRow>
                    </TableHeader>
                    <tbody>
                        {exports.data.length === 0 && (
                            <TableEmpty colSpan={who === 'all' ? 7 : 6}>
                                No exports yet.
                            </TableEmpty>
                        )}
                        {exports.data.map((e) => (
                            <TableRow key={e.id}>
                                <TableCell className="whitespace-nowrap">
                                    {formatDateTime(e.created_at, tz)}
                                </TableCell>
                                <TableCell>
                                    {TYPES[e.type] ?? e.type}
                                    <div className="text-xs text-muted-foreground">
                                        {e.format.toUpperCase()} ·{' '}
                                        {e.scope === 'team'
                                            ? 'team data'
                                            : 'organization data'}
                                        {Object.keys(e.filters).length > 0 &&
                                            ' · filtered'}
                                    </div>
                                </TableCell>
                                {who === 'all' && (
                                    <TableCell>
                                        {e.requested_by ?? '—'}
                                    </TableCell>
                                )}
                                <TableCell>
                                    <Badge variant={STATUS[e.status].variant}>
                                        {STATUS[e.status].label}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {e.rows?.toLocaleString() ?? '—'}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {e.status === 'completed' && e.expires_at
                                        ? formatDateTime(e.expires_at, tz)
                                        : '—'}
                                </TableCell>
                                <TableCell className="text-right">
                                    {e.can_download ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <a
                                                href={
                                                    ExportController.download(
                                                        e.id,
                                                    ).url
                                                }
                                            >
                                                Download {size(e.size)}
                                            </a>
                                        </Button>
                                    ) : (
                                        <span className="text-xs text-muted-foreground">
                                            {e.downloads > 0
                                                ? `Downloaded ${e.downloads}×`
                                                : ''}
                                        </span>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={exports} />
            </PageBody>
        </AppLayout>
    );
}
