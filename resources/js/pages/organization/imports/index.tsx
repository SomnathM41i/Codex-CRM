import { Head, Link, usePage } from '@inertiajs/react';
import ImportController from '@/actions/App/Http/Controllers/Organization/ImportController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import type { ImportSummary, Paginated } from '@/types';
import { importStatusVariant } from '@/types/imports';

export default function ImportsIndex({
    imports,
    canCreate,
}: {
    imports: Paginated<ImportSummary>;
    canCreate: boolean;
}) {
    const { organization } = usePage().props;

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Imports', href: ImportController.index() }]}
        >
            <Head title="Imports" />
            <PageBody>
                <PageHeader
                    title="Imports"
                    description="Bring leads in from Excel (.xlsx) or CSV files. Every file is checked and previewed before any lead is created."
                    actions={
                        canCreate && (
                            <Button asChild>
                                <Link href={ImportController.create()}>
                                    New import
                                </Link>
                            </Button>
                        )
                    }
                />
                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>File</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Rows</TableHead>
                            <TableHead className="text-right">
                                Imported
                            </TableHead>
                            <TableHead className="text-right">
                                Not imported
                            </TableHead>
                            <TableHead>Uploaded</TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {imports.data.length === 0 && (
                            <TableEmpty colSpan={6}>No imports yet.</TableEmpty>
                        )}
                        {imports.data.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell>
                                    <Link
                                        href={ImportController.show(item.id)}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {item.name}
                                    </Link>
                                    <div className="text-xs text-muted-foreground">
                                        #{item.id} · {item.source ?? '—'}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            importStatusVariant[item.status]
                                        }
                                    >
                                        {item.status_label}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {item.total_rows || '—'}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {item.status === 'completed'
                                        ? item.imported_count
                                        : '—'}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {item.total_rows
                                        ? item.invalid_count +
                                          item.duplicate_in_file_count +
                                          item.duplicate_existing_count +
                                          item.failed_count
                                        : '—'}
                                </TableCell>
                                <TableCell>
                                    <div>{item.uploaded_by ?? '—'}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {formatDateTime(
                                            item.created_at,
                                            organization?.timezone,
                                        )}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={imports} />
            </PageBody>
        </AppLayout>
    );
}
