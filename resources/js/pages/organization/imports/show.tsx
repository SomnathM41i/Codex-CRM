import {
    Head,
    Link,
    router,
    useForm,
    usePage,
    usePoll,
} from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import ImportController from '@/actions/App/Http/Controllers/Organization/ImportController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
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
import type {
    ImportRow,
    ImportSummary,
    ImportTarget,
    Paginated,
} from '@/types';
import { importStatusVariant } from '@/types/imports';

type Mapping = {
    headers: string[];
    sample: string[][];
    targets: ImportTarget[];
    suggested: (string | null)[];
    sources: { id: number; name: string }[];
    sourceId: number | null;
};

type Rows = {
    filter: string;
    filters: { value: string; label: string }[];
    page: Paginated<ImportRow>;
};

const RUNNING = ['validating', 'importing'];

export default function ImportShow({
    import: item,
    canManage,
    cancellable,
    mapping,
    rows,
}: {
    import: ImportSummary;
    canManage: boolean;
    cancellable: boolean;
    mapping?: Mapping;
    rows?: Rows;
}) {
    const { organization } = usePage().props;
    const running = RUNNING.includes(item.status);

    const { start, stop } = usePoll(2500, {}, { autoStart: false });
    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [running, start, stop]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Imports', href: ImportController.index() },
                { title: `#${item.id}`, href: ImportController.show(item.id) },
            ]}
        >
            <Head title={`Import #${item.id}`} />
            <PageBody>
                <PageHeader
                    title={item.file}
                    description={`Import #${item.id} · uploaded by ${item.uploaded_by ?? '—'} on ${formatDateTime(item.created_at, organization?.timezone)}${item.source ? ` · source: ${item.source}` : ''}`}
                    actions={
                        <div className="flex items-center gap-2">
                            <Badge variant={importStatusVariant[item.status]}>
                                {item.status_label}
                            </Badge>
                            {canManage && cancellable && (
                                <CancelButton id={item.id} />
                            )}
                        </div>
                    }
                />

                {mapping && <MappingForm id={item.id} mapping={mapping} />}

                {running && <Progress item={item} />}

                {item.status === 'failed' && (
                    <Alert variant="destructive">
                        <AlertTitle>The import did not finish</AlertTitle>
                        <AlertDescription>
                            {item.failure_message}
                        </AlertDescription>
                    </Alert>
                )}

                {item.status === 'cancelled' && (
                    <Alert>
                        <AlertTitle>Cancelled</AlertTitle>
                        <AlertDescription>
                            This import was cancelled. No leads were created
                            from it.
                        </AlertDescription>
                    </Alert>
                )}

                {['ready', 'completed', 'failed'].includes(item.status) &&
                    item.total_rows > 0 && <Stats item={item} />}

                {item.status === 'ready' && canManage && (
                    <ReadyActions item={item} />
                )}

                {item.status === 'completed' && (
                    <Alert>
                        <AlertTitle>
                            {item.imported_count.toLocaleString()} leads
                            imported
                        </AlertTitle>
                        <AlertDescription>
                            They are in the lead pool with the default status,
                            ready to be assigned. Rows that were not imported
                            are listed below.{' '}
                            <Link
                                href={LeadController.index({
                                    query: { import: item.id },
                                })}
                                className="underline underline-offset-4"
                            >
                                See the imported leads
                            </Link>
                        </AlertDescription>
                    </Alert>
                )}

                {!canManage && !running && item.status !== 'cancelled' && (
                    <p className="text-sm text-muted-foreground">
                        Row details are visible to people who can import leads.
                    </p>
                )}

                {rows && <RowsTable id={item.id} item={item} rows={rows} />}
            </PageBody>
        </AppLayout>
    );
}

function MappingForm({ id, mapping }: { id: number; mapping: Mapping }) {
    const form = useForm<{
        columns: (string | null)[];
        lead_source_id: number | '';
    }>({
        columns: mapping.suggested,
        lead_source_id: mapping.sourceId ?? '',
    });

    const chosen = form.data.columns.filter(Boolean) as string[];
    const missing = mapping.targets.filter(
        (target) => target.required && !chosen.includes(target.value),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(ImportController.mapping(id), { preserveScroll: true });
    };

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form onSubmit={submit} className="space-y-6">
            <FormSection
                title="Step 2: match the columns"
                description="Tell us what each column of the file holds. Columns set to 'Do not import' are ignored. Suggestions are based on the column names."
            >
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2 font-medium">
                                    Column in the file
                                </th>
                                <th className="px-3 py-2 font-medium">
                                    First values
                                </th>
                                <th className="px-3 py-2 font-medium">
                                    Import as
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {mapping.headers.map((header, index) => (
                                <tr key={index} className="border-t align-top">
                                    <td className="px-3 py-2 font-medium">
                                        {header}
                                    </td>
                                    <td className="max-w-xs px-3 py-2 text-muted-foreground">
                                        <div className="truncate">
                                            {mapping.sample
                                                .slice(0, 3)
                                                .map((row) => row[index] ?? '')
                                                .filter(Boolean)
                                                .join(' · ') || '—'}
                                        </div>
                                    </td>
                                    <td className="w-56 px-3 py-2">
                                        <NativeSelect
                                            aria-label={`Import ${header} as`}
                                            value={
                                                form.data.columns[index] ?? ''
                                            }
                                            onChange={(event) => {
                                                const next = [
                                                    ...form.data.columns,
                                                ];
                                                next[index] =
                                                    event.target.value || null;
                                                form.setData('columns', next);
                                            }}
                                        >
                                            <option value="">
                                                Do not import
                                            </option>
                                            {mapping.targets.map((target) => (
                                                <option
                                                    key={target.value}
                                                    value={target.value}
                                                    disabled={
                                                        chosen.includes(
                                                            target.value,
                                                        ) &&
                                                        form.data.columns[
                                                            index
                                                        ] !== target.value
                                                    }
                                                >
                                                    {target.label}
                                                    {target.required
                                                        ? ' *'
                                                        : ''}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <InputError
                                            message={errors[`columns.${index}`]}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {missing.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Still to choose:{' '}
                        {missing.map((target) => target.label).join(', ')}.
                    </p>
                )}
                <InputError message={form.errors.columns} />
            </FormSection>

            <FormSection
                title="Lead source"
                description="Where these leads came from. Used in reports."
            >
                <FormField
                    label="Source"
                    htmlFor="lead_source_id"
                    error={form.errors.lead_source_id}
                >
                    <NativeSelect
                        id="lead_source_id"
                        value={form.data.lead_source_id}
                        onChange={(event) =>
                            form.setData(
                                'lead_source_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            )
                        }
                    >
                        <option value="">Choose…</option>
                        {mapping.sources.map((source) => (
                            <option key={source.id} value={source.id}>
                                {source.name}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>
            </FormSection>

            <div className="flex justify-end">
                <Button
                    type="submit"
                    disabled={form.processing || missing.length > 0}
                >
                    {form.processing && <Spinner />}
                    Check the rows
                </Button>
            </div>
        </form>
    );
}

function Progress({ item }: { item: ImportSummary }) {
    const validating = item.status === 'validating';

    return (
        <Alert>
            <Spinner />
            <AlertTitle>
                {validating
                    ? item.prepared
                        ? 'Checking the rows…'
                        : 'Reading the file…'
                    : 'Creating the leads…'}
            </AlertTitle>
            <AlertDescription>
                {validating
                    ? item.prepared
                        ? `Checked up to row ${item.processed_row.toLocaleString()} · ${item.total_rows.toLocaleString()} data rows in the file.`
                        : 'Large Excel files take up to a minute to read.'
                    : `Up to row ${item.processed_row.toLocaleString()} of the file, ${item.valid_rows.toLocaleString()} leads to create.`}{' '}
                This runs in the background: you can leave this page and come
                back later.
            </AlertDescription>
        </Alert>
    );
}

function Stats({ item }: { item: ImportSummary }) {
    const stats = [
        item.status === 'completed'
            ? { label: 'Imported', value: item.imported_count }
            : { label: 'Ready to import', value: item.valid_rows },
        { label: 'Invalid', value: item.invalid_count },
        { label: 'Repeated in the file', value: item.duplicate_in_file_count },
        { label: 'Already a lead', value: item.duplicate_existing_count },
    ];

    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {stats.map((stat) => (
                <div key={stat.label} className="rounded-xl border p-4">
                    <div className="text-sm text-muted-foreground">
                        {stat.label}
                    </div>
                    <div className="text-2xl font-semibold tabular-nums">
                        {stat.value.toLocaleString()}
                    </div>
                </div>
            ))}
        </div>
    );
}

function ReadyActions({ item }: { item: ImportSummary }) {
    const [processing, setProcessing] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
            <p className="text-sm text-muted-foreground">
                Step 3: check the rows below. Only the rows ready to import
                become leads; the others are listed in the problem report.
            </p>
            <div className="flex gap-2">
                <Button
                    variant="outline"
                    onClick={() => router.post(ImportController.remap(item.id))}
                >
                    Change the mapping
                </Button>
                <Dialog>
                    <DialogTrigger asChild>
                        <Button disabled={item.valid_rows === 0}>
                            Import {item.valid_rows.toLocaleString()} leads
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Import {item.valid_rows.toLocaleString()} leads?
                            </DialogTitle>
                            <DialogDescription>
                                The leads are created in the pool with the
                                default status. This cannot be undone from this
                                screen.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button variant="outline">Not yet</Button>
                            </DialogClose>
                            <Button
                                disabled={processing}
                                onClick={() =>
                                    router.post(
                                        ImportController.confirm(item.id),
                                        {},
                                        {
                                            onStart: () => setProcessing(true),
                                            onFinish: () =>
                                                setProcessing(false),
                                        },
                                    )
                                }
                            >
                                {processing && <Spinner />}
                                Import
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
            <InputError message={errors.import} className="w-full" />
        </div>
    );
}

function CancelButton({ id }: { id: number }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm">
                    Cancel import
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Cancel this import?</DialogTitle>
                    <DialogDescription>
                        The uploaded file and the checked rows are deleted. No
                        leads are created.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Keep it</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={() => router.post(ImportController.cancel(id))}
                    >
                        Cancel import
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RowsTable({
    id,
    item,
    rows,
}: {
    id: number;
    item: ImportSummary;
    rows: Rows;
}) {
    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap gap-1">
                    {rows.filters.map((filter) => (
                        <Button
                            key={filter.value}
                            size="sm"
                            variant={
                                rows.filter === filter.value
                                    ? 'secondary'
                                    : 'ghost'
                            }
                            asChild
                        >
                            <Link
                                href={ImportController.show(id, {
                                    query: { status: filter.value },
                                })}
                                preserveScroll
                                preserveState
                            >
                                {filter.label}
                            </Link>
                        </Button>
                    ))}
                </div>
                {item.has_problems && (
                    <Button variant="outline" size="sm" asChild>
                        <a href={ImportController.errorReport(id).url}>
                            Download problem rows (CSV)
                        </a>
                    </Button>
                )}
            </div>
            <Table>
                <TableHeader>
                    <tr>
                        <TableHead className="w-16 text-right">Row</TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead>Mobile</TableHead>
                        <TableHead>Email</TableHead>
                        <TableHead>Location</TableHead>
                        <TableHead>Category</TableHead>
                        <TableHead>Problem</TableHead>
                    </tr>
                </TableHeader>
                <tbody>
                    {rows.page.data.length === 0 && (
                        <TableEmpty colSpan={7}>No rows here.</TableEmpty>
                    )}
                    {rows.page.data.map((row) => (
                        <TableRow key={row.id}>
                            <TableCell className="text-right text-muted-foreground tabular-nums">
                                {row.row_number}
                            </TableCell>
                            <TableCell>{row.name || '—'}</TableCell>
                            <TableCell className="tabular-nums">
                                {row.mobile || '—'}
                            </TableCell>
                            <TableCell>{row.email ?? '—'}</TableCell>
                            <TableCell>{row.location ?? '—'}</TableCell>
                            <TableCell>{row.category ?? '—'}</TableCell>
                            <TableCell
                                className={cn(
                                    'text-sm',
                                    row.errors.length > 0 && 'text-destructive',
                                )}
                            >
                                {row.errors.join(' ') || '—'}
                            </TableCell>
                        </TableRow>
                    ))}
                </tbody>
            </Table>
            <Pagination page={rows.page} />
        </section>
    );
}
