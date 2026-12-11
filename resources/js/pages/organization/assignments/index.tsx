import type { FormDataConvertible } from '@inertiajs/core';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AssignmentController from '@/actions/App/Http/Controllers/Organization/AssignmentController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import type { RecipientValue } from '@/components/assignments/recipient-picker';
import { RecipientPicker } from '@/components/assignments/recipient-picker';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { AssignOptions, AssignSource, Option } from '@/types';

type Filters = Record<string, FormDataConvertible> & {
    cf?: Record<string, FormDataConvertible>;
};

type Named = { id: number; name: string };

type Props = {
    source: AssignSource;
    sources: AssignSource[];
    filters: Filters;
    available: number;
    options: AssignOptions;
    filterOptions: {
        statuses: Named[];
        sources: Named[];
        categories: Named[];
        imports: Named[];
        temperatures: Option[];
        customFields: {
            key: string;
            label: string;
            type: string;
            options: Option[];
        }[];
    };
    batches: {
        id: number;
        method: string;
        count: number;
        days: number | null;
        by: string | null;
        at: string | null;
    }[];
};

export default function AssignmentsIndex({
    source,
    sources,
    filters,
    available,
    options,
    filterOptions,
    batches,
}: Props) {
    const { organization } = usePage().props;
    const form = useForm({
        kind: 'telecaller' as RecipientValue['kind'],
        recipients: [] as number[],
        team_id: '' as number | '',
        per_person: 10 as number | '',
        days: options.defaultDays as number | '',
    });

    const reload = (nextSource: AssignSource, nextFilters: Filters) =>
        router.get(
            AssignmentController.index().url,
            { source: nextSource, filters: nextFilters },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['source', 'filters', 'available'],
            },
        );

    const setFilter = (key: string, value: string) =>
        reload(source, { ...filters, [key]: value || undefined } as Filters);
    const setCustom = (key: string, value: string) =>
        reload(source, {
            ...filters,
            cf: { ...(filters.cf ?? {}), [key]: value || undefined },
        } as Filters);

    const teamSize =
        form.data.team_id === ''
            ? 0
            : options.telecallers.filter((t) => t.team_id === form.data.team_id)
                  .length;
    const people =
        form.data.kind === 'manager_allocation'
            ? form.data.recipients.length
            : form.data.team_id !== ''
              ? teamSize
              : form.data.recipients.length;
    const total = Math.min(
        Number(form.data.per_person || 0) * people,
        available,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            source,
            mode: 'quantity',
            filters,
            team_id: data.team_id === '' ? null : data.team_id,
            days: data.kind === 'telecaller' ? data.days : null,
        }));
        form.submit(AssignmentController.store(), { preserveScroll: true });
    };

    const selects: {
        key: string;
        label: string;
        options: { value: string | number; label: string }[];
    }[] = [
        {
            key: 'status',
            label: 'Status',
            options: filterOptions.statuses.map((s) => ({
                value: s.id,
                label: s.name,
            })),
        },
        {
            key: 'source',
            label: 'Source',
            options: filterOptions.sources.map((s) => ({
                value: s.id,
                label: s.name,
            })),
        },
        {
            key: 'category',
            label: 'Category',
            options: filterOptions.categories.map((s) => ({
                value: s.id,
                label: s.name,
            })),
        },
        {
            key: 'temperature',
            label: 'Temperature',
            options: [
                { value: 'none', label: 'Not set' },
                ...filterOptions.temperatures,
            ],
        },
        ...(filterOptions.imports.length > 0
            ? [
                  {
                      key: 'import',
                      label: 'Import',
                      options: filterOptions.imports.map((s) => ({
                          value: s.id,
                          label: s.name,
                      })),
                  },
              ]
            : []),
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Leads', href: LeadController.index() },
                { title: 'Assign leads', href: AssignmentController.index() },
            ]}
        >
            <Head title="Assign leads" />
            <PageBody>
                <PageHeader
                    title="Assign leads"
                    description="Hand out a number of leads at once. To pick individual leads, select them in the lead list."
                />

                {sources.length > 1 && (
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={source}
                        onValueChange={(value) =>
                            value && reload(value as AssignSource, {})
                        }
                    >
                        <ToggleGroupItem value="pool">
                            From the pool
                        </ToggleGroupItem>
                        <ToggleGroupItem value="allocation">
                            My allocated leads
                        </ToggleGroupItem>
                    </ToggleGroup>
                )}

                <div className="grid gap-6 lg:grid-cols-5">
                    <section className="space-y-4 rounded-xl border p-4 md:p-6 lg:col-span-2">
                        <h2 className="font-medium">1. Which leads</h2>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                            {selects.map((s) => (
                                <FormField
                                    key={s.key}
                                    label={s.label}
                                    htmlFor={`f-${s.key}`}
                                >
                                    <NativeSelect
                                        id={`f-${s.key}`}
                                        value={String(filters[s.key] ?? '')}
                                        onChange={(e) =>
                                            setFilter(s.key, e.target.value)
                                        }
                                    >
                                        <option value="">Any</option>
                                        {s.options.map((o) => (
                                            <option
                                                key={o.value}
                                                value={o.value}
                                            >
                                                {o.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                            ))}
                            {filterOptions.customFields
                                .filter((f) => f.options.length > 0)
                                .map((f) => (
                                    <FormField
                                        key={f.key}
                                        label={f.label}
                                        htmlFor={`cf-${f.key}`}
                                    >
                                        <NativeSelect
                                            id={`cf-${f.key}`}
                                            value={String(
                                                filters.cf?.[f.key] ?? '',
                                            )}
                                            onChange={(e) =>
                                                setCustom(f.key, e.target.value)
                                            }
                                        >
                                            <option value="">Any</option>
                                            {f.options.map((o) => (
                                                <option
                                                    key={o.value}
                                                    value={o.value}
                                                >
                                                    {o.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                ))}
                        </div>
                        <p className="rounded-md bg-muted px-3 py-2 text-sm">
                            <strong className="tabular-nums">
                                {available.toLocaleString()}
                            </strong>{' '}
                            {source === 'pool'
                                ? 'leads available in the pool'
                                : 'of your allocated leads'}{' '}
                            match. Oldest leads go first.
                        </p>
                    </section>

                    <form
                        onSubmit={submit}
                        className="space-y-4 rounded-xl border p-4 md:p-6 lg:col-span-3"
                    >
                        <h2 className="font-medium">2. To whom</h2>
                        <RecipientPicker
                            options={options}
                            source={source}
                            value={{
                                kind: form.data.kind,
                                recipients: form.data.recipients,
                                team_id: form.data.team_id,
                            }}
                            onChange={(v) =>
                                form.setData({
                                    ...form.data,
                                    kind: v.kind,
                                    recipients: v.recipients,
                                    team_id: v.team_id,
                                })
                            }
                        />
                        <InputError message={form.errors.recipients} />
                        <InputError message={form.errors.team_id} />

                        <div className="flex flex-wrap gap-4">
                            <FormField
                                label="Leads per person"
                                htmlFor="per_person"
                                error={form.errors.per_person}
                            >
                                <Input
                                    id="per_person"
                                    type="number"
                                    min={1}
                                    max={options.maxLeads}
                                    value={form.data.per_person}
                                    onChange={(e) =>
                                        form.setData(
                                            'per_person',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                    required
                                    className="w-32"
                                />
                            </FormField>
                            {form.data.kind === 'telecaller' && (
                                <FormField
                                    label="Days"
                                    htmlFor="days"
                                    error={form.errors.days}
                                    hint={`Access ends exactly this many days from now (max ${options.maxDays}).`}
                                >
                                    <Input
                                        id="days"
                                        type="number"
                                        min={1}
                                        max={options.maxDays}
                                        value={form.data.days}
                                        onChange={(e) =>
                                            form.setData(
                                                'days',
                                                e.target.value
                                                    ? Number(e.target.value)
                                                    : '',
                                            )
                                        }
                                        required
                                        className="w-32"
                                    />
                                </FormField>
                            )}
                        </div>
                        <InputError
                            message={
                                (form.errors as Record<string, string>).leads
                            }
                        />

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    total === 0 ||
                                    total > options.maxLeads
                                }
                            >
                                {form.data.kind === 'manager_allocation'
                                    ? 'Allocate'
                                    : 'Assign'}{' '}
                                {total.toLocaleString()}{' '}
                                {total === 1 ? 'lead' : 'leads'}
                            </Button>
                            {total > options.maxLeads && (
                                <span className="text-sm text-destructive">
                                    At most {options.maxLeads.toLocaleString()}{' '}
                                    leads per action.
                                </span>
                            )}
                        </div>
                    </form>
                </div>

                <section className="space-y-3">
                    <h2 className="font-medium">Recent actions</h2>
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>When</TableHead>
                                <TableHead>How</TableHead>
                                <TableHead>Leads</TableHead>
                                <TableHead>Days</TableHead>
                                <TableHead>By</TableHead>
                            </tr>
                        </TableHeader>
                        <tbody>
                            {batches.length === 0 && (
                                <TableEmpty colSpan={5}>
                                    Nothing handed out yet.
                                </TableEmpty>
                            )}
                            {batches.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDateTime(
                                            b.at,
                                            organization?.timezone,
                                        )}
                                    </TableCell>
                                    <TableCell>{b.method}</TableCell>
                                    <TableCell className="tabular-nums">
                                        {b.count}
                                    </TableCell>
                                    <TableCell>{b.days ?? '—'}</TableCell>
                                    <TableCell>{b.by ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </section>
            </PageBody>
        </AppLayout>
    );
}
