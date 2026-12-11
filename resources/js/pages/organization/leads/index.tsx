import type { FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, SlidersHorizontal } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AssignmentController from '@/actions/App/Http/Controllers/Organization/AssignmentController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import {
    AssignDialog,
    RevokeDialog,
} from '@/components/assignments/assignment-dialogs';
import { FormField } from '@/components/form-field';
import { ExportLeadsDialog } from '@/components/leads/export-leads-dialog';
import { StatusBadge, TemperatureBadge } from '@/components/leads/lead-badges';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import type {
    AssignOptions,
    CustomFieldUi,
    LeadListItem,
    LeadOptions,
    Paginated,
} from '@/types';

type Filters = Record<string, FormDataConvertible> & {
    cf?: Record<string, FormDataConvertible>;
};

const SIMPLE_KEYS = [
    'status',
    'stage',
    'temperature',
    'source',
    'category',
    'state',
    'created_from',
    'created_to',
    'assignee',
] as const;

export default function LeadsIndex({
    leads,
    filters,
    options,
    canCreate,
    assign,
    export: exportScope,
}: {
    leads: Paginated<LeadListItem>;
    filters: Filters;
    options: LeadOptions & {
        customFields: CustomFieldUi[];
        holders: { value: string; label: string }[];
    };
    canCreate: boolean;
    assign: AssignOptions | null;
    export: 'organization' | 'team' | null;
}) {
    const { organization } = usePage().props;
    const [selected, setSelected] = useState<number[]>([]);
    const pageIds = leads.data.map((lead) => lead.id);
    const allSelected =
        pageIds.length > 0 && pageIds.every((id) => selected.includes(id));
    const toggle = (id: number, checked: boolean) =>
        setSelected((current) =>
            checked ? [...current, id] : current.filter((s) => s !== id),
        );
    const clearSelection = () => setSelected([]);
    const columns = assign ? 7 : 6;
    const [draft, setDraft] = useState<Filters>(() => ({
        ...filters,
        cf: { ...(filters.cf ?? {}) },
    }));
    const [open, setOpen] = useState(
        () =>
            SIMPLE_KEYS.some((key) => filters[key]) ||
            Object.keys(filters.cf ?? {}).length > 0,
    );

    const active =
        SIMPLE_KEYS.filter((key) => filters[key]).length +
        Object.values(filters.cf ?? {}).filter((v) =>
            typeof v === 'object' && v !== null
                ? Object.values(v).some(Boolean)
                : Boolean(v),
        ).length;

    const visit = (next: Filters) => {
        clearSelection();
        router.get(LeadController.index().url, clean(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit({ ...draft, page: undefined });
    };

    const set = (key: string, value: FormDataConvertible) =>
        setDraft((current) => ({ ...current, [key]: value }));
    const setCf = (key: string, value: FormDataConvertible) =>
        setDraft((current) => ({
            ...current,
            cf: { ...(current.cf ?? {}), [key]: value },
        }));

    const sortBy = (column: string) => {
        const dir =
            filters.sort === column && filters.dir !== 'asc' ? 'asc' : 'desc';
        visit({ ...filters, sort: column, dir, page: undefined });
    };

    const sortIcon = (column: string) =>
        (filters.sort ?? 'created_at') === column ? (
            filters.dir === 'asc' ? (
                <ArrowUp className="inline size-3" />
            ) : (
                <ArrowDown className="inline size-3" />
            )
        ) : null;

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Leads', href: LeadController.index() }]}
        >
            <Head title="Leads" />
            <PageBody>
                <PageHeader
                    title="Leads"
                    description="Only the leads you have access to are listed."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {exportScope && (
                                <ExportLeadsDialog
                                    filters={filters as Record<string, unknown>}
                                    teamOnly={exportScope === 'team'}
                                />
                            )}
                            {assign && (
                                <Button variant="outline" asChild>
                                    <Link href={AssignmentController.index()}>
                                        Assign in bulk
                                    </Link>
                                </Button>
                            )}
                            {canCreate && (
                                <Button asChild>
                                    <Link href={LeadController.create()}>
                                        New lead
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <form onSubmit={submit} className="space-y-3">
                    <div className="flex flex-wrap gap-2">
                        <Input
                            className="max-w-sm"
                            placeholder="Search name, mobile or email"
                            value={String(draft.q ?? '')}
                            onChange={(e) => set('q', e.target.value)}
                            aria-label="Search leads"
                        />
                        <Button type="submit">Search</Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen((v) => !v)}
                            aria-expanded={open}
                        >
                            <SlidersHorizontal />
                            Filters
                            {active > 0 && (
                                <Badge variant="secondary">{active}</Badge>
                            )}
                        </Button>
                        {(active > 0 || Boolean(filters.q)) && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setDraft({ cf: {} });
                                    visit({});
                                }}
                            >
                                Clear all
                            </Button>
                        )}
                    </div>

                    {open && (
                        <div className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4">
                            <SelectFilter
                                label="Status"
                                value={draft.status}
                                onChange={(v) => set('status', v)}
                                options={options.statuses.map((s) => ({
                                    value: String(s.id),
                                    label: s.name,
                                }))}
                            />
                            <SelectFilter
                                label="Stage"
                                value={draft.stage}
                                onChange={(v) => set('stage', v)}
                                options={options.stages}
                            />
                            <SelectFilter
                                label="Temperature"
                                value={draft.temperature}
                                onChange={(v) => set('temperature', v)}
                                options={[
                                    ...options.temperatures,
                                    { value: 'none', label: 'Not rated' },
                                ]}
                            />
                            <SelectFilter
                                label="Assignment"
                                value={draft.state}
                                onChange={(v) => set('state', v)}
                                options={options.states}
                            />
                            {options.holders.length > 0 && (
                                <SelectFilter
                                    label="Assigned to"
                                    value={draft.assignee}
                                    onChange={(v) => set('assignee', v)}
                                    options={options.holders}
                                />
                            )}
                            <SelectFilter
                                label="Source"
                                value={draft.source}
                                onChange={(v) => set('source', v)}
                                options={options.sources.map((s) => ({
                                    value: String(s.id),
                                    label: s.name,
                                }))}
                            />
                            <SelectFilter
                                label="Category"
                                value={draft.category}
                                onChange={(v) => set('category', v)}
                                options={options.categories.map((c) => ({
                                    value: String(c.id),
                                    label: c.name,
                                }))}
                            />
                            <FormField
                                label="Created from"
                                htmlFor="created_from"
                            >
                                <Input
                                    id="created_from"
                                    type="date"
                                    value={String(draft.created_from ?? '')}
                                    onChange={(e) =>
                                        set('created_from', e.target.value)
                                    }
                                />
                            </FormField>
                            <FormField label="Created to" htmlFor="created_to">
                                <Input
                                    id="created_to"
                                    type="date"
                                    value={String(draft.created_to ?? '')}
                                    onChange={(e) =>
                                        set('created_to', e.target.value)
                                    }
                                />
                            </FormField>
                            {options.customFields.map((field) => (
                                <CustomFilter
                                    key={field.key}
                                    field={field}
                                    value={draft.cf?.[field.key]}
                                    onChange={(v) => setCf(field.key, v)}
                                />
                            ))}
                            <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                                <Button type="submit">Apply filters</Button>
                            </div>
                        </div>
                    )}
                </form>

                {assign && selected.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 rounded-md border bg-muted/40 px-3 py-2 text-sm">
                        <span className="mr-2">{selected.length} selected</span>
                        {assign.pool && (
                            <AssignDialog
                                trigger={<Button size="sm">Assign</Button>}
                                leadIds={selected}
                                source="pool"
                                options={assign}
                                onDone={clearSelection}
                            />
                        )}
                        {assign.distribute && (
                            <AssignDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        Give my allocated leads to telecallers
                                    </Button>
                                }
                                leadIds={selected}
                                source="allocation"
                                options={assign}
                                onDone={clearSelection}
                            />
                        )}
                        <RevokeDialog
                            trigger={
                                <Button size="sm" variant="ghost">
                                    Revoke assignments
                                </Button>
                            }
                            leadIds={selected.slice(0, assign.maxBulkRevoke)}
                            onDone={clearSelection}
                        />
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={clearSelection}
                        >
                            Clear
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            Leads that do not qualify are skipped.
                        </span>
                    </div>
                )}

                <Table>
                    <TableHeader>
                        <tr>
                            {assign && (
                                <TableHead className="w-8">
                                    <Checkbox
                                        aria-label="Select all leads on this page"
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
                                                              !pageIds.includes(
                                                                  id,
                                                              ),
                                                      ),
                                            )
                                        }
                                    />
                                </TableHead>
                            )}
                            <TableHead>
                                <button
                                    type="button"
                                    onClick={() => sortBy('name')}
                                    className="font-medium"
                                >
                                    Lead {sortIcon('name')}
                                </button>
                            </TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Temperature</TableHead>
                            <TableHead>Category</TableHead>
                            <TableHead>Assigned to</TableHead>
                            <TableHead>
                                <button
                                    type="button"
                                    onClick={() => sortBy('created_at')}
                                    className="font-medium"
                                >
                                    Created {sortIcon('created_at')}
                                </button>
                            </TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {leads.data.length === 0 && (
                            <TableEmpty colSpan={columns}>
                                No leads match.
                            </TableEmpty>
                        )}
                        {leads.data.map((lead) => (
                            <TableRow key={lead.id}>
                                {assign && (
                                    <TableCell>
                                        <Checkbox
                                            aria-label={`Select ${lead.name}`}
                                            checked={selected.includes(lead.id)}
                                            onCheckedChange={(c) =>
                                                toggle(lead.id, c === true)
                                            }
                                        />
                                    </TableCell>
                                )}
                                <TableCell>
                                    <Link
                                        href={LeadController.show(lead.id)}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {lead.name}
                                    </Link>
                                    <div className="text-xs text-muted-foreground tabular-nums">
                                        {lead.mobile}
                                        {lead.location
                                            ? ` · ${lead.location}`
                                            : ''}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <StatusBadge status={lead.status} />
                                </TableCell>
                                <TableCell>
                                    <TemperatureBadge
                                        value={lead.temperature}
                                    />
                                </TableCell>
                                <TableCell>{lead.category ?? '—'}</TableCell>
                                <TableCell>
                                    {lead.assignee ? (
                                        <>
                                            <div>{lead.assignee}</div>
                                            {lead.expires_at && (
                                                <div className="text-xs text-muted-foreground">
                                                    until{' '}
                                                    {formatDateTime(
                                                        lead.expires_at,
                                                        organization?.timezone,
                                                    )}
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground capitalize">
                                            {lead.state.replace('_', ' ')}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatDate(
                                        lead.created_at,
                                        organization?.timezone,
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <div className="flex items-center justify-between gap-4">
                    <div className="flex-1">
                        <Pagination page={leads} />
                    </div>
                    <NativeSelect
                        className="w-28"
                        aria-label="Leads per page"
                        value={String(filters.per_page ?? 25)}
                        onChange={(e) =>
                            visit({
                                ...filters,
                                per_page: e.target.value,
                                page: undefined,
                            })
                        }
                    >
                        {[25, 50, 100].map((n) => (
                            <option key={n} value={n}>
                                {n} / page
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            </PageBody>
        </AppLayout>
    );
}

function SelectFilter({
    label,
    value,
    onChange,
    options,
}: {
    label: string;
    value: FormDataConvertible;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
}) {
    const id = `filter-${label.toLowerCase().replace(/\W+/g, '-')}`;

    return (
        <FormField label={label} htmlFor={id}>
            <NativeSelect
                id={id}
                value={typeof value === 'string' ? value : ''}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Any</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </NativeSelect>
        </FormField>
    );
}

function CustomFilter({
    field,
    value,
    onChange,
}: {
    field: CustomFieldUi;
    value: FormDataConvertible;
    onChange: (value: FormDataConvertible) => void;
}) {
    const range = (value && typeof value === 'object' ? value : {}) as Record<
        string,
        string
    >;
    const id = `cf-${field.key}`;

    if (field.type === 'select' || field.type === 'multi_select') {
        return (
            <SelectFilter
                label={field.label}
                value={value}
                onChange={onChange}
                options={field.options}
            />
        );
    }

    if (field.type === 'boolean') {
        return (
            <SelectFilter
                label={field.label}
                value={value}
                onChange={onChange}
                options={[
                    { value: '1', label: 'Yes' },
                    { value: '0', label: 'No' },
                ]}
            />
        );
    }

    if (field.type === 'number' || field.type === 'decimal') {
        return (
            <FormField label={field.label} htmlFor={id}>
                <div className="flex gap-2">
                    <Input
                        id={id}
                        type="number"
                        placeholder="Min"
                        value={range.min ?? ''}
                        onChange={(e) =>
                            onChange({ ...range, min: e.target.value })
                        }
                    />
                    <Input
                        type="number"
                        placeholder="Max"
                        aria-label={`${field.label} maximum`}
                        value={range.max ?? ''}
                        onChange={(e) =>
                            onChange({ ...range, max: e.target.value })
                        }
                    />
                </div>
            </FormField>
        );
    }

    if (field.type === 'date' || field.type === 'datetime') {
        return (
            <FormField label={field.label} htmlFor={id}>
                <div className="flex gap-2">
                    <Input
                        id={id}
                        type="date"
                        value={range.from ?? ''}
                        onChange={(e) =>
                            onChange({ ...range, from: e.target.value })
                        }
                    />
                    <Input
                        type="date"
                        aria-label={`${field.label} to`}
                        value={range.to ?? ''}
                        onChange={(e) =>
                            onChange({ ...range, to: e.target.value })
                        }
                    />
                </div>
            </FormField>
        );
    }

    return (
        <FormField label={field.label} htmlFor={id}>
            <Input
                id={id}
                placeholder="Contains…"
                value={typeof value === 'string' ? value : ''}
                onChange={(e) => onChange(e.target.value)}
            />
        </FormField>
    );
}

/** Drops empty values so the URL only carries filters that are set. */
function clean(filters: Filters): Record<string, FormDataConvertible> {
    const out: Record<string, FormDataConvertible> = {};

    for (const [key, value] of Object.entries(filters)) {
        if (key === 'cf') {
            const cf: Record<string, FormDataConvertible> = {};

            for (const [field, v] of Object.entries(
                (value ?? {}) as Record<string, FormDataConvertible>,
            )) {
                if (v && typeof v === 'object') {
                    const parts = Object.fromEntries(
                        Object.entries(v).filter(([, part]) => part !== ''),
                    );

                    if (Object.keys(parts).length > 0) {
                        cf[field] = parts;
                    }
                } else if (v !== '' && v !== null && v !== undefined) {
                    cf[field] = v;
                }
            }

            if (Object.keys(cf).length > 0) {
                out.cf = cf;
            }
        } else if (value !== '' && value !== null && value !== undefined) {
            out[key] = value;
        }
    }

    return out;
}
