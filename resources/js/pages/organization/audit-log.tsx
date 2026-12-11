import { Head, router, usePage } from '@inertiajs/react';
import AuditLogController from '@/actions/App/Http/Controllers/Organization/AuditLogController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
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
import type { Paginated } from '@/types';

type LogRow = {
    id: number;
    action: string;
    actor: string;
    subject_type: string | null;
    subject_id: number | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
};

type Props = {
    logs: Paginated<LogRow>;
    filters: { action?: string };
    actions: string[];
};

function show(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return typeof value === 'object' ? JSON.stringify(value) : String(value);
}

export default function AuditLog({ logs, filters, actions }: Props) {
    const { organization } = usePage().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Audit log', href: AuditLogController.index() },
            ]}
        >
            <Head title="Audit log" />
            <PageBody>
                <PageHeader
                    title="Audit log"
                    description="Every change to users, roles, teams and settings. Entries cannot be edited or deleted."
                />
                <NativeSelect
                    className="w-auto max-w-xs"
                    value={filters.action ?? ''}
                    onChange={(e) =>
                        router.get(
                            AuditLogController.index.url(),
                            e.target.value ? { action: e.target.value } : {},
                            { preserveState: true, replace: true },
                        )
                    }
                >
                    <option value="">All actions</option>
                    {actions.map((action) => (
                        <option key={action} value={action}>
                            {action}
                        </option>
                    ))}
                </NativeSelect>
                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>When</TableHead>
                            <TableHead>Who</TableHead>
                            <TableHead>Action</TableHead>
                            <TableHead>Changes</TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {logs.data.length === 0 && (
                            <TableEmpty colSpan={4}>No entries.</TableEmpty>
                        )}
                        {logs.data.map((log) => {
                            const keys = Array.from(
                                new Set([
                                    ...Object.keys(log.old_values ?? {}),
                                    ...Object.keys(log.new_values ?? {}),
                                ]),
                            );

                            return (
                                <TableRow key={log.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDateTime(
                                            log.created_at,
                                            organization?.timezone,
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {log.actor}
                                        {log.ip_address && (
                                            <div className="text-xs text-muted-foreground">
                                                {log.ip_address}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="font-mono text-xs">
                                        {log.action}
                                    </TableCell>
                                    <TableCell>
                                        <dl className="grid gap-0.5 text-xs">
                                            {keys.map((key) => (
                                                <div
                                                    key={key}
                                                    className="break-all"
                                                >
                                                    <dt className="inline font-medium">
                                                        {key}:{' '}
                                                    </dt>
                                                    <dd className="inline">
                                                        {log.old_values &&
                                                            key in
                                                                log.old_values && (
                                                                <span className="text-muted-foreground line-through">
                                                                    {show(
                                                                        log
                                                                            .old_values[
                                                                            key
                                                                        ],
                                                                    )}
                                                                </span>
                                                            )}{' '}
                                                        {log.new_values &&
                                                            key in
                                                                log.new_values && (
                                                                <span>
                                                                    {show(
                                                                        log
                                                                            .new_values[
                                                                            key
                                                                        ],
                                                                    )}
                                                                </span>
                                                            )}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </tbody>
                </Table>
                <Pagination page={logs} />
            </PageBody>
        </AppLayout>
    );
}
