import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CorrectionController from '@/actions/App/Http/Controllers/Organization/CorrectionController';
import ImportController from '@/actions/App/Http/Controllers/Organization/ImportController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import { AssignmentPanel } from '@/components/assignments/assignment-panel';
import { CommunicationPanel } from '@/components/communications/communication-panel';
import { FormField } from '@/components/form-field';
import { CorrectionList } from '@/components/leads/correction-list';
import { StatusBadge, TemperatureBadge } from '@/components/leads/lead-badges';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ReasonDialog } from '@/components/reason-dialog';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type {
    CorrectionItem,
    LeadAbilities,
    LeadAssignmentPanel,
    LeadCommunications,
    LeadDetail,
    LeadOptions,
    Option,
    Paginated,
    TimelineEntry,
} from '@/types';

type Props = {
    lead: LeadDetail & {
        custom: { key: string; label: string; value: string | null }[];
    };
    abilities: Required<LeadAbilities>;
    timeline: Paginated<TimelineEntry>;
    timelineRestricted: boolean;
    corrections: CorrectionItem[];
    correctableFields: Option[];
    options: LeadOptions | null;
    assignment: LeadAssignmentPanel;
    communications: LeadCommunications;
};

export default function LeadShow({
    lead,
    abilities,
    timeline,
    timelineRestricted,
    corrections,
    correctableFields,
    options,
    assignment,
    communications,
}: Props) {
    const { organization } = usePage().props;
    const tz = organization?.timezone;
    const closed = lead.closed_at !== null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Leads', href: LeadController.index() },
                { title: lead.name, href: LeadController.show(lead.id) },
            ]}
        >
            <Head title={lead.name} />
            <PageBody>
                <PageHeader
                    title={lead.name}
                    description={`${lead.mobile}${lead.email ? ` · ${lead.email}` : ''}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {abilities.correction &&
                                correctableFields.length > 0 && (
                                    <CorrectionDialog
                                        leadId={lead.id}
                                        fields={correctableFields}
                                    />
                                )}
                            {(abilities.identity || abilities.status) && (
                                <Button variant="outline" asChild>
                                    <Link href={LeadController.edit(lead.id)}>
                                        Edit
                                    </Link>
                                </Button>
                            )}
                            {abilities.delete && (
                                <ReasonDialog
                                    trigger={
                                        <Button variant="ghost">Delete</Button>
                                    }
                                    title="Delete this lead?"
                                    description="The lead disappears from lists. Its history is kept, and its mobile number still counts as a duplicate for imports."
                                    url={LeadController.destroy(lead.id).url}
                                    method="delete"
                                    confirmLabel="Delete lead"
                                    destructive
                                />
                            )}
                        </div>
                    }
                />

                {closed && (
                    <Alert>
                        <AlertDescription>
                            Closed as{' '}
                            <strong>
                                {lead.closed_reason === 'converted'
                                    ? 'converted'
                                    : 'lost'}
                            </strong>{' '}
                            on {formatDateTime(lead.closed_at, tz)}.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <section className="rounded-xl border p-4 md:p-6">
                            <h2 className="mb-4 font-medium">Details</h2>
                            <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                                <Item label="Status">
                                    <StatusBadge status={lead.status} />
                                </Item>
                                <Item label="Temperature">
                                    <TemperatureBadge
                                        value={lead.temperature}
                                    />
                                </Item>
                                <Item label="Category">
                                    {lead.category ?? '—'}
                                </Item>
                                <Item label="Source">{lead.source ?? '—'}</Item>
                                <Item label="Location">
                                    {lead.location ?? '—'}
                                </Item>
                                <Item label="Assignment">
                                    {lead.assignment?.assignee ? (
                                        <>
                                            {lead.assignment.assignee}
                                            {lead.assignment.team &&
                                                ` (${lead.assignment.team})`}
                                            {lead.assignment.expires_at && (
                                                <div className="text-xs text-muted-foreground">
                                                    until{' '}
                                                    {formatDateTime(
                                                        lead.assignment
                                                            .expires_at,
                                                        tz,
                                                    )}
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        lead.state_label
                                    )}
                                </Item>
                                <Item label="Last contacted">
                                    {formatDateTime(lead.last_contacted_at, tz)}
                                </Item>
                                <Item label="Next follow-up">
                                    {formatDateTime(lead.next_followup_at, tz)}
                                </Item>
                                <Item label="Origin">
                                    {lead.origin.type === 'import' ? (
                                        <>
                                            Imported
                                            {lead.origin.file ? (
                                                <>
                                                    {' from '}
                                                    <Link
                                                        href={ImportController.show(
                                                            lead.origin
                                                                .import_id,
                                                        )}
                                                        className="underline underline-offset-4"
                                                    >
                                                        {lead.origin.file}
                                                    </Link>
                                                </>
                                            ) : null}
                                        </>
                                    ) : (
                                        <>
                                            Added by hand
                                            {lead.origin.by
                                                ? ` by ${lead.origin.by}`
                                                : ''}
                                        </>
                                    )}
                                    <div className="text-xs text-muted-foreground">
                                        {formatDateTime(lead.created_at, tz)}
                                    </div>
                                </Item>
                            </dl>
                        </section>

                        {lead.custom.length > 0 && (
                            <section className="rounded-xl border p-4 md:p-6">
                                <h2 className="mb-4 font-medium">
                                    More details
                                </h2>
                                <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                                    {lead.custom.map((field) => (
                                        <Item
                                            key={field.key}
                                            label={field.label}
                                        >
                                            {field.value ?? '—'}
                                        </Item>
                                    ))}
                                </dl>
                            </section>
                        )}

                        <CommunicationPanel
                            leadId={lead.id}
                            data={communications}
                            timeZone={tz}
                        />

                        {corrections.length > 0 && (
                            <section className="space-y-3">
                                <h2 className="font-medium">
                                    Correction requests
                                </h2>
                                <CorrectionList
                                    items={corrections}
                                    timezone={tz}
                                />
                            </section>
                        )}
                    </div>

                    <div className="space-y-6">
                        {abilities.status && options && !closed && (
                            <QuickStatus lead={lead} options={options} />
                        )}

                        <AssignmentPanel
                            leadId={lead.id}
                            panel={assignment}
                            timezone={tz}
                        />

                        <section className="space-y-3">
                            <h2 className="font-medium">History</h2>
                            {timelineRestricted && (
                                <p className="text-xs text-muted-foreground">
                                    This lead is now with another team: you see
                                    its history up to then, and what your teams
                                    did.
                                </p>
                            )}
                            <ol className="space-y-4 border-l pl-4">
                                {timeline.data.length === 0 && (
                                    <li className="text-sm text-muted-foreground">
                                        No history yet.
                                    </li>
                                )}
                                {timeline.data.map((entry) => (
                                    <li key={entry.id} className="text-sm">
                                        <div className="font-medium">
                                            {entry.title}
                                        </div>
                                        {entry.details.map((detail, i) => (
                                            <div
                                                key={i}
                                                className="break-words text-muted-foreground"
                                            >
                                                {detail}
                                            </div>
                                        ))}
                                        <div className="text-xs text-muted-foreground">
                                            {entry.user ?? 'System'} ·{' '}
                                            {formatDateTime(entry.at, tz)}
                                        </div>
                                    </li>
                                ))}
                            </ol>
                            <Pagination page={timeline} />
                        </section>
                    </div>
                </div>
            </PageBody>
        </AppLayout>
    );
}

function Item({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5">{children}</dd>
        </div>
    );
}

function QuickStatus({
    lead,
    options,
}: {
    lead: LeadDetail;
    options: LeadOptions;
}) {
    const form = useForm({
        lead_status_id: lead.status?.id ?? '',
        temperature: lead.temperature ?? '',
    });
    const target = options.statuses.find(
        (s) => s.id === Number(form.data.lead_status_id),
    );
    const closing = target !== undefined && target.stage !== 'open';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            temperature: data.temperature || null,
        }));
        form.submit(LeadController.update(lead.id), { preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border p-4 md:p-6"
        >
            <h2 className="font-medium">Update</h2>
            <FormField
                label="Status"
                htmlFor="quick-status"
                error={form.errors.lead_status_id}
            >
                <NativeSelect
                    id="quick-status"
                    value={form.data.lead_status_id}
                    onChange={(e) =>
                        form.setData('lead_status_id', Number(e.target.value))
                    }
                >
                    {options.statuses.map((status) => (
                        <option key={status.id} value={status.id}>
                            {status.name}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                label="Temperature"
                htmlFor="quick-temperature"
                error={form.errors.temperature}
            >
                <NativeSelect
                    id="quick-temperature"
                    value={form.data.temperature}
                    onChange={(e) =>
                        form.setData('temperature', e.target.value)
                    }
                >
                    <option value="">Not rated</option>
                    {options.temperatures.map((t) => (
                        <option key={t.value} value={t.value}>
                            {t.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            {closing && (
                <p className="text-sm text-amber-700 dark:text-amber-400">
                    “{target?.name}” closes the lead: its assignment ends and
                    pending follow-ups are cancelled.
                </p>
            )}
            <Button type="submit" disabled={form.processing || !form.isDirty}>
                {form.processing && <Spinner />}
                Save
            </Button>
        </form>
    );
}

function CorrectionDialog({
    leadId,
    fields,
}: {
    leadId: number;
    fields: Option[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        field: fields[0]?.value ?? '',
        proposed_value: '',
        reason: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(CorrectionController.store(leadId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">Request a correction</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Request a correction</DialogTitle>
                        <DialogDescription>
                            A manager reviews it. The lead changes only when the
                            correction is approved.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="Field"
                        htmlFor="correction-field"
                        error={form.errors.field}
                    >
                        <NativeSelect
                            id="correction-field"
                            value={form.data.field}
                            onChange={(e) =>
                                form.setData('field', e.target.value)
                            }
                        >
                            {fields.map((field) => (
                                <option key={field.value} value={field.value}>
                                    {field.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField
                        label="Correct value"
                        htmlFor="correction-value"
                        error={form.errors.proposed_value}
                    >
                        <Input
                            id="correction-value"
                            value={form.data.proposed_value}
                            onChange={(e) =>
                                form.setData('proposed_value', e.target.value)
                            }
                            required
                        />
                    </FormField>
                    <FormField
                        label="Why"
                        htmlFor="correction-reason"
                        error={form.errors.reason}
                    >
                        <Textarea
                            id="correction-reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            required
                            minLength={3}
                            maxLength={500}
                        />
                    </FormField>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Send for review
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
