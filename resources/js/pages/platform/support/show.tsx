import { Head, Link, router, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import SupportSessionController from '@/actions/App/Http/Controllers/Platform/SupportSessionController';
import SupportViewController from '@/actions/App/Http/Controllers/Platform/SupportViewController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
import { cn } from '@/lib/utils';

type Section = 'overview' | 'users' | 'activity' | 'lead';
type ConfigItem = { name: string; detail: string | null; active: boolean };

type Props = {
    section: Section;
    profile?: {
        name: string;
        code: string;
        status: string;
        timezone: string;
        default_country: string;
        created_at: string | null;
        settings: Record<string, unknown> | null;
    };
    counts?: Record<string, number>;
    states?: { label: string; total: number }[];
    teams?: {
        name: string;
        active: boolean;
        managers: number;
        telecallers: number;
    }[];
    config?: Record<
        'statuses' | 'sources' | 'categories' | 'fields',
        ConfigItem[]
    >;
    users?: {
        id: number;
        name: string;
        email: string;
        status: string;
        roles: string[];
        teams: string[];
        two_factor: boolean;
        last_login_at: string | null;
    }[];
    imports?: {
        id: number;
        file: string;
        status: string;
        rows: number;
        imported: number;
        problems: number;
        by: string | null;
        message: string | null;
        created_at: string | null;
    }[];
    logs?: {
        id: number;
        action: string;
        actor: string;
        subject: string | null;
        created_at: string;
    }[];
    q?: string;
    lead?: {
        id: number;
        name: string;
        mobile: string;
        email: string | null;
        status: string | null;
        stage: string | null;
        source: string | null;
        state: string;
        assignee: string | null;
        expires_at: string | null;
        created_at: string | null;
        last_contacted_at: string | null;
        next_followup_at: string | null;
        closed_at: string | null;
        deleted: boolean;
        history: { id: number; event: string; by: string; at: string | null }[];
    } | null;
};

const TABS: { key: Section; label: string }[] = [
    { key: 'overview', label: 'Overview' },
    { key: 'users', label: 'Users' },
    { key: 'activity', label: 'Imports & audit log' },
    { key: 'lead', label: 'Look up a lead' },
];

const COUNT_LABELS: Record<string, string> = {
    users_active: 'Active users',
    users_inactive: 'Inactive users',
    teams: 'Sales teams',
    leads: 'Leads',
    reviews_pending: 'Leads waiting for review',
    followups_overdue: 'Overdue follow-ups',
    corrections_pending: 'Pending corrections',
};

export default function SupportShow(props: Props) {
    const { support } = usePage().props;
    const id = support?.id ?? 0;
    const tz = props.profile?.timezone;
    const href = (key: Section) =>
        ({
            overview: SupportViewController.overview(id),
            users: SupportViewController.users(id),
            activity: SupportViewController.activity(id),
            lead: SupportViewController.lead(id),
        })[key];

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Support access',
                    href: SupportSessionController.index(),
                },
                {
                    title: support?.organization ?? 'Organization',
                    href: href('overview'),
                },
            ]}
        >
            <Head title={`Support · ${support?.organization ?? ''}`} />
            <PageBody>
                <div className="flex flex-wrap items-center gap-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                    <ShieldAlert className="size-4 shrink-0" />
                    <span className="flex-1">
                        Read-only support access to{' '}
                        <strong>{support?.organization}</strong> until{' '}
                        {formatDateTime(support?.expires_at)}. Every page you
                        open is recorded in the organization&apos;s audit log.
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(SupportSessionController.end(id).url)
                        }
                    >
                        End access
                    </Button>
                </div>

                <PageHeader title={support?.organization ?? 'Organization'} />
                <nav className="flex flex-wrap gap-2">
                    {TABS.map((tab) => (
                        <Button
                            key={tab.key}
                            size="sm"
                            variant={
                                props.section === tab.key
                                    ? 'default'
                                    : 'outline'
                            }
                            asChild
                        >
                            <Link href={href(tab.key)}>{tab.label}</Link>
                        </Button>
                    ))}
                </nav>

                {props.section === 'overview' && (
                    <Overview {...props} tz={tz} />
                )}
                {props.section === 'users' && <Users {...props} />}
                {props.section === 'activity' && <Activity {...props} />}
                {props.section === 'lead' && <Lead {...props} id={id} />}
            </PageBody>
        </AppLayout>
    );
}

function Overview({
    profile,
    counts,
    states,
    teams,
    config,
    tz,
}: Props & { tz?: string }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Organization</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        <dt className="text-muted-foreground">Code</dt>
                        <dd>{profile?.code}</dd>
                        <dt className="text-muted-foreground">Status</dt>
                        <dd>{profile?.status}</dd>
                        <dt className="text-muted-foreground">Timezone</dt>
                        <dd>{profile?.timezone}</dd>
                        <dt className="text-muted-foreground">
                            Default country
                        </dt>
                        <dd>{profile?.default_country}</dd>
                        <dt className="text-muted-foreground">Created</dt>
                        <dd>{formatDateTime(profile?.created_at, tz)}</dd>
                        {Object.entries(profile?.settings ?? {}).map(
                            ([key, value]) => (
                                <FragmentRow
                                    key={key}
                                    label={key.replaceAll('_', ' ')}
                                    value={String(value)}
                                />
                            ),
                        )}
                    </dl>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Numbers</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        {Object.entries(counts ?? {}).map(([key, value]) => (
                            <FragmentRow
                                key={key}
                                label={COUNT_LABELS[key] ?? key}
                                value={value.toLocaleString()}
                            />
                        ))}
                        {(states ?? [])
                            .filter((s) => s.total > 0)
                            .map((s) => (
                                <FragmentRow
                                    key={s.label}
                                    label={`Leads: ${s.label}`}
                                    value={s.total.toLocaleString()}
                                />
                            ))}
                    </dl>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Sales teams</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Team</TableHead>
                                <TableHead className="text-right">
                                    Managers
                                </TableHead>
                                <TableHead className="text-right">
                                    Telecallers
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <tbody>
                            {(teams ?? []).length === 0 && (
                                <TableEmpty colSpan={3}>No teams.</TableEmpty>
                            )}
                            {(teams ?? []).map((t) => (
                                <TableRow key={t.name}>
                                    <TableCell>
                                        {t.name}
                                        {!t.active && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Inactive
                                            </Badge>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {t.managers}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {t.telecallers}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Lead configuration</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    {(
                        ['statuses', 'sources', 'categories', 'fields'] as const
                    ).map((key) => (
                        <div key={key}>
                            <h3 className="mb-1 text-sm font-medium capitalize">
                                {key === 'fields' ? 'Custom fields' : key}
                            </h3>
                            <ul className="space-y-0.5 text-sm">
                                {(config?.[key] ?? []).length === 0 && (
                                    <li className="text-muted-foreground">
                                        None
                                    </li>
                                )}
                                {(config?.[key] ?? []).map((item) => (
                                    <li
                                        key={item.name}
                                        className={cn(
                                            !item.active &&
                                                'text-muted-foreground line-through',
                                        )}
                                    >
                                        {item.name}
                                        {item.detail && (
                                            <span className="text-xs text-muted-foreground">
                                                {' '}
                                                · {item.detail}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </CardContent>
            </Card>
        </div>
    );
}

function FragmentRow({ label, value }: { label: string; value: string }) {
    return (
        <>
            <dt className="text-muted-foreground capitalize">{label}</dt>
            <dd className="tabular-nums">{value}</dd>
        </>
    );
}

function Users({ users }: Props) {
    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>Name</TableHead>
                    <TableHead>Roles</TableHead>
                    <TableHead>Teams</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>Last sign-in</TableHead>
                </TableRow>
            </TableHeader>
            <tbody>
                {(users ?? []).length === 0 && (
                    <TableEmpty colSpan={5}>No users.</TableEmpty>
                )}
                {(users ?? []).map((u) => (
                    <TableRow key={u.id}>
                        <TableCell>
                            {u.name}
                            <div className="text-xs text-muted-foreground">
                                {u.email}
                            </div>
                        </TableCell>
                        <TableCell>{u.roles.join(', ') || '—'}</TableCell>
                        <TableCell>{u.teams.join(', ') || '—'}</TableCell>
                        <TableCell>
                            <Badge
                                variant={
                                    u.status === 'active'
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {u.status}
                            </Badge>
                            {u.two_factor && (
                                <Badge variant="outline" className="ml-1">
                                    2FA
                                </Badge>
                            )}
                        </TableCell>
                        <TableCell className="whitespace-nowrap">
                            {formatDateTime(u.last_login_at)}
                        </TableCell>
                    </TableRow>
                ))}
            </tbody>
        </Table>
    );
}

function Activity({ imports, logs }: Props) {
    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Recent imports</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>When</TableHead>
                                <TableHead>File</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Rows
                                </TableHead>
                                <TableHead className="text-right">
                                    Imported
                                </TableHead>
                                <TableHead className="text-right">
                                    Problems
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <tbody>
                            {(imports ?? []).length === 0 && (
                                <TableEmpty colSpan={6}>No imports.</TableEmpty>
                            )}
                            {(imports ?? []).map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDateTime(i.created_at)}
                                    </TableCell>
                                    <TableCell>
                                        {i.file}
                                        <div className="text-xs text-muted-foreground">
                                            {i.by}
                                        </div>
                                        {i.message && (
                                            <div className="text-xs text-destructive">
                                                {i.message}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>{i.status}</TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {i.rows}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {i.imported}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {i.problems}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Audit log (latest 100, actions only)</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>When</TableHead>
                                <TableHead>Action</TableHead>
                                <TableHead>By</TableHead>
                                <TableHead>Subject</TableHead>
                            </TableRow>
                        </TableHeader>
                        <tbody>
                            {(logs ?? []).length === 0 && (
                                <TableEmpty colSpan={4}>No entries.</TableEmpty>
                            )}
                            {(logs ?? []).map((l) => (
                                <TableRow key={l.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDateTime(l.created_at)}
                                    </TableCell>
                                    <TableCell className="font-mono text-xs">
                                        {l.action}
                                    </TableCell>
                                    <TableCell>{l.actor}</TableCell>
                                    <TableCell className="text-xs text-muted-foreground">
                                        {l.subject ?? '—'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </CardContent>
            </Card>
        </div>
    );
}

function Lead({ q, lead, id }: Props & { id: number }) {
    const [term, setTerm] = useState(q ?? '');

    return (
        <div className="space-y-4">
            <form
                className="flex max-w-md gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(SupportViewController.lead(id).url, { q: term });
                }}
            >
                <Input
                    aria-label="Lead ID or mobile number"
                    placeholder="Lead ID or exact mobile number"
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                />
                <Button type="submit">Look up</Button>
            </form>
            <p className="text-sm text-muted-foreground">
                One lead at a time. Contact details are masked and the history
                shows events only, without call notes or note text.
            </p>
            {q && lead === null && (
                <p className="text-sm">No lead matches “{q}”.</p>
            )}
            {lead && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                #{lead.id} {lead.name}
                                {lead.deleted && (
                                    <Badge
                                        variant="destructive"
                                        className="ml-2"
                                    >
                                        Deleted
                                    </Badge>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-2 gap-2 text-sm">
                                <FragmentRow
                                    label="Mobile"
                                    value={lead.mobile}
                                />
                                <FragmentRow
                                    label="Email"
                                    value={lead.email ?? '—'}
                                />
                                <FragmentRow
                                    label="Status"
                                    value={`${lead.status ?? '—'} (${lead.stage ?? '—'})`}
                                />
                                <FragmentRow
                                    label="Source"
                                    value={lead.source ?? '—'}
                                />
                                <FragmentRow
                                    label="Assignment"
                                    value={lead.state}
                                />
                                <FragmentRow
                                    label="Assigned to"
                                    value={lead.assignee ?? '—'}
                                />
                                <FragmentRow
                                    label="Assignment ends"
                                    value={formatDateTime(lead.expires_at)}
                                />
                                <FragmentRow
                                    label="Created"
                                    value={formatDateTime(lead.created_at)}
                                />
                                <FragmentRow
                                    label="Last contacted"
                                    value={formatDateTime(
                                        lead.last_contacted_at,
                                    )}
                                />
                                <FragmentRow
                                    label="Next follow-up"
                                    value={formatDateTime(
                                        lead.next_followup_at,
                                    )}
                                />
                                <FragmentRow
                                    label="Closed"
                                    value={formatDateTime(lead.closed_at)}
                                />
                            </dl>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>History (events only)</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="space-y-1 text-sm">
                                {lead.history.map((h) => (
                                    <li
                                        key={h.id}
                                        className="flex justify-between gap-3"
                                    >
                                        <span>
                                            {h.event}{' '}
                                            <span className="text-muted-foreground">
                                                · {h.by}
                                            </span>
                                        </span>
                                        <span className="whitespace-nowrap text-muted-foreground">
                                            {formatDateTime(h.at)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                </div>
            )}
        </div>
    );
}
