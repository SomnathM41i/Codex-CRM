import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import ReviewController from '@/actions/App/Http/Controllers/Organization/ReviewController';
import { ReviewDecisionDialog } from '@/components/assignments/review-dialogs';
import { StatusBadge } from '@/components/leads/lead-badges';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import type { AssignOptions, Paginated } from '@/types';

type ReviewItem = {
    id: number;
    lead: {
        id: number;
        name: string | null;
        mobile: string | null;
        status: { name: string; color: string | null; stage: string } | null;
    };
    trigger: string;
    trigger_label: string;
    team: string | null;
    previous_user: string | null;
    since: string | null;
    held_by: string | null;
    reason: string | null;
};

type Props = {
    reviews: Paginated<ReviewItem>;
    status: 'pending' | 'on_hold';
    counts: { pending: number; on_hold: number };
    teams: { id: number; name: string }[];
    team: string;
    adminQueue: boolean;
    options: AssignOptions | null;
};

export default function ReviewsIndex({
    reviews,
    status,
    counts,
    teams,
    team,
    adminQueue,
    options,
}: Props) {
    const { organization } = usePage().props;
    const [selected, setSelected] = useState<number[]>([]);
    const pageIds = reviews.data.map((r) => r.id);
    const allSelected =
        pageIds.length > 0 && pageIds.every((id) => selected.includes(id));
    const clear = () => setSelected([]);

    const visit = (next: { status?: string; team?: string }) => {
        clear();
        router.get(
            ReviewController.index().url,
            { status, team: team || undefined, ...next },
            { preserveScroll: true, replace: true },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Review queue', href: ReviewController.index() },
            ]}
        >
            <Head title="Review queue" />
            <PageBody>
                <PageHeader
                    title="Review queue"
                    description="Leads whose assignment expired or was revoked, whose telecaller was deactivated, or that were reopened. Decide what happens next."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={status}
                        onValueChange={(value) =>
                            value && visit({ status: value })
                        }
                    >
                        <ToggleGroupItem value="pending">
                            Waiting ({counts.pending})
                        </ToggleGroupItem>
                        <ToggleGroupItem value="on_hold">
                            On hold ({counts.on_hold})
                        </ToggleGroupItem>
                    </ToggleGroup>
                    {(teams.length > 1 || adminQueue) && (
                        <NativeSelect
                            className="w-56"
                            aria-label="Team"
                            value={team}
                            onChange={(e) => visit({ team: e.target.value })}
                        >
                            <option value="">All my teams</option>
                            {adminQueue && (
                                <option value="none">
                                    No team (admin queue)
                                </option>
                            )}
                            {teams.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </div>

                {selected.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 rounded-md border bg-muted/40 px-3 py-2 text-sm">
                        <span className="mr-2">{selected.length} selected</span>
                        <ReviewDecisionDialog
                            trigger={<Button size="sm">Reassign</Button>}
                            action="reassign"
                            reviewIds={selected}
                            options={options}
                            onDone={clear}
                        />
                        {status === 'pending' ? (
                            <ReviewDecisionDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        Hold
                                    </Button>
                                }
                                action="hold"
                                reviewIds={selected}
                                options={options}
                                onDone={clear}
                            />
                        ) : (
                            <ReviewDecisionDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        Release hold
                                    </Button>
                                }
                                action="release"
                                reviewIds={selected}
                                options={options}
                                onDone={clear}
                            />
                        )}
                        <ReviewDecisionDialog
                            trigger={
                                <Button size="sm" variant="ghost">
                                    Return to pool
                                </Button>
                            }
                            action="pool"
                            reviewIds={selected}
                            options={options}
                            onDone={clear}
                        />
                        <Button size="sm" variant="ghost" onClick={clear}>
                            Clear
                        </Button>
                    </div>
                )}

                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead className="w-8">
                                <Checkbox
                                    aria-label="Select all on this page"
                                    checked={allSelected}
                                    onCheckedChange={(c) =>
                                        setSelected(
                                            c === true
                                                ? Array.from(
                                                      new Set([
                                                          ...selected,
                                                          ...pageIds,
                                                      ]),
                                                  )
                                                : selected.filter(
                                                      (id) =>
                                                          !pageIds.includes(id),
                                                  ),
                                        )
                                    }
                                />
                            </TableHead>
                            <TableHead>Lead</TableHead>
                            <TableHead>Why</TableHead>
                            <TableHead>Last telecaller</TableHead>
                            <TableHead>Team</TableHead>
                            <TableHead>Since</TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {reviews.data.length === 0 && (
                            <TableEmpty colSpan={6}>
                                Nothing to review here.
                            </TableEmpty>
                        )}
                        {reviews.data.map((r) => (
                            <TableRow key={r.id}>
                                <TableCell>
                                    <Checkbox
                                        aria-label={`Select ${r.lead.name ?? 'lead'}`}
                                        checked={selected.includes(r.id)}
                                        onCheckedChange={(c) =>
                                            setSelected((current) =>
                                                c === true
                                                    ? [...current, r.id]
                                                    : current.filter(
                                                          (id) => id !== r.id,
                                                      ),
                                            )
                                        }
                                    />
                                </TableCell>
                                <TableCell>
                                    <Link
                                        href={LeadController.show(r.lead.id)}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {r.lead.name}
                                    </Link>
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground tabular-nums">
                                        {r.lead.mobile}
                                        <StatusBadge status={r.lead.status} />
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Badge variant="outline">
                                        {r.trigger_label}
                                    </Badge>
                                    {status === 'on_hold' && (
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            {r.held_by &&
                                                `Held by ${r.held_by}`}
                                            {r.reason && ` · ${r.reason}`}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell>{r.previous_user ?? '—'}</TableCell>
                                <TableCell>
                                    {r.team ?? (
                                        <span className="text-muted-foreground">
                                            Admin queue
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatDateTime(
                                        r.since,
                                        organization?.timezone,
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={reviews} />
            </PageBody>
        </AppLayout>
    );
}
