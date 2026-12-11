import { Head, Link, router, useForm } from '@inertiajs/react';
import SupportSessionController from '@/actions/App/Http/Controllers/Platform/SupportSessionController';
import SupportViewController from '@/actions/App/Http/Controllers/Platform/SupportViewController';
import { FormField } from '@/components/form-field';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types';

type Session = {
    id: number;
    organization: string | null;
    by: string | null;
    mine: boolean;
    reason: string;
    ticket: string | null;
    started_at: string;
    expires_at: string;
    ended_at: string | null;
    open: boolean;
    views: number;
};

type Props = {
    sessions: Paginated<Session>;
    who: 'mine' | 'all';
    canSeeAll: boolean;
    organizations: { id: number; name: string; code: string }[];
    minutes: number;
};

export default function SupportIndex({
    sessions,
    who,
    canSeeAll,
    organizations,
    minutes,
}: Props) {
    const preselected =
        typeof window === 'undefined'
            ? ''
            : (new URLSearchParams(window.location.search).get(
                  'organization',
              ) ?? '');
    const form = useForm({
        organization_id: preselected,
        reason: '',
        ticket_reference: '',
    });

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Support access',
                    href: SupportSessionController.index(),
                },
            ]}
        >
            <Head title="Support access" />
            <PageBody>
                <PageHeader
                    title="Support access"
                    description={`Read-only access to one organization for ${minutes} minutes. The organization's administrators are told at once, and every page you open is recorded in their audit log.`}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Open support access</CardTitle>
                        <CardDescription>
                            You will see the set-up, users, imports and audit
                            log, and can look up one lead by ID or mobile number
                            (contact details masked). You cannot change anything
                            or export data.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid max-w-xl gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(SupportSessionController.store().url);
                            }}
                        >
                            <FormField
                                label="Organization"
                                htmlFor="organization_id"
                                error={form.errors.organization_id}
                            >
                                <NativeSelect
                                    id="organization_id"
                                    required
                                    value={form.data.organization_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'organization_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Choose…</option>
                                    {organizations.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.name} ({o.code})
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField
                                label="Reason"
                                htmlFor="reason"
                                error={form.errors.reason}
                                hint="Shown to the organization's administrators."
                            >
                                <Textarea
                                    id="reason"
                                    required
                                    minLength={10}
                                    maxLength={500}
                                    value={form.data.reason}
                                    onChange={(e) =>
                                        form.setData('reason', e.target.value)
                                    }
                                />
                            </FormField>
                            <FormField
                                label="Ticket reference (optional)"
                                htmlFor="ticket_reference"
                                error={form.errors.ticket_reference}
                            >
                                <Input
                                    id="ticket_reference"
                                    maxLength={100}
                                    value={form.data.ticket_reference}
                                    onChange={(e) =>
                                        form.setData(
                                            'ticket_reference',
                                            e.target.value,
                                        )
                                    }
                                />
                            </FormField>
                            <div>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Open read-only access
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-base font-semibold">Sessions</h2>
                    {canSeeAll && (
                        <NativeSelect
                            className="w-56"
                            aria-label="Whose sessions"
                            value={who}
                            onChange={(e) =>
                                router.get(
                                    SupportSessionController.index().url,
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
                            <option value="mine">My sessions</option>
                            <option value="all">All platform staff</option>
                        </NativeSelect>
                    )}
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Started</TableHead>
                            <TableHead>Organization</TableHead>
                            {who === 'all' && <TableHead>By</TableHead>}
                            <TableHead>Reason</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">
                                Pages viewed
                            </TableHead>
                            <TableHead className="text-right">
                                Actions
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <tbody>
                        {sessions.data.length === 0 && (
                            <TableEmpty colSpan={who === 'all' ? 7 : 6}>
                                No support sessions yet.
                            </TableEmpty>
                        )}
                        {sessions.data.map((s) => (
                            <TableRow key={s.id}>
                                <TableCell className="whitespace-nowrap">
                                    {formatDateTime(s.started_at)}
                                </TableCell>
                                <TableCell>{s.organization ?? '—'}</TableCell>
                                {who === 'all' && (
                                    <TableCell>{s.by ?? '—'}</TableCell>
                                )}
                                <TableCell className="max-w-xs">
                                    <span className="line-clamp-2">
                                        {s.reason}
                                    </span>
                                    {s.ticket && (
                                        <span className="text-xs text-muted-foreground">
                                            Ticket {s.ticket}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {s.open ? (
                                        <Badge>
                                            Open until{' '}
                                            {formatDateTime(s.expires_at)}
                                        </Badge>
                                    ) : (
                                        <Badge variant="outline">
                                            {s.ended_at ? 'Ended' : 'Expired'}
                                        </Badge>
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {s.views}
                                </TableCell>
                                <TableCell className="text-right">
                                    {s.open && s.mine && (
                                        <div className="flex justify-end gap-2">
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={SupportViewController.overview(
                                                        s.id,
                                                    )}
                                                >
                                                    Continue
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        SupportSessionController.end(
                                                            s.id,
                                                        ).url,
                                                    )
                                                }
                                            >
                                                End
                                            </Button>
                                        </div>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={sessions} />
            </PageBody>
        </AppLayout>
    );
}
