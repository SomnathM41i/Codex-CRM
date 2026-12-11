import { Head, Link, router } from '@inertiajs/react';
import CustomFieldController from '@/actions/App/Http/Controllers/Organization/CustomFieldController';
import { PageBody, PageHeader } from '@/components/page-header';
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

type Field = {
    id: number;
    key: string;
    label: string;
    type: string;
    is_required: boolean;
    is_filterable: boolean;
    is_importable: boolean;
    telecaller_access: string;
    archived: boolean;
    values_count: number;
};

export default function CustomFieldsIndex({ fields }: { fields: Field[] }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Custom fields', href: CustomFieldController.index() },
            ]}
        >
            <Head title="Custom fields" />
            <PageBody>
                <PageHeader
                    title="Custom fields"
                    description="Extra lead details for your business, e.g. age or education for matrimony, order value for e-commerce."
                    actions={
                        <Button asChild>
                            <Link href={CustomFieldController.create()}>
                                New field
                            </Link>
                        </Button>
                    }
                />
                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>Field</TableHead>
                            <TableHead>Type</TableHead>
                            <TableHead>Options</TableHead>
                            <TableHead>Telecallers</TableHead>
                            <TableHead className="text-right">
                                Leads with a value
                            </TableHead>
                            <TableHead />
                        </tr>
                    </TableHeader>
                    <tbody>
                        {fields.length === 0 && (
                            <TableEmpty colSpan={6}>
                                No custom fields yet.
                            </TableEmpty>
                        )}
                        {fields.map((field) => (
                            <TableRow
                                key={field.id}
                                className={
                                    field.archived ? 'opacity-60' : undefined
                                }
                            >
                                <TableCell>
                                    <div className="font-medium">
                                        {field.label}{' '}
                                        {field.archived && (
                                            <Badge variant="outline">
                                                Archived
                                            </Badge>
                                        )}
                                    </div>
                                    <div className="font-mono text-xs text-muted-foreground">
                                        {field.key}
                                    </div>
                                </TableCell>
                                <TableCell className="capitalize">
                                    {field.type.replace('_', ' ')}
                                </TableCell>
                                <TableCell className="space-x-1">
                                    {field.is_required && (
                                        <Badge variant="secondary">
                                            Required
                                        </Badge>
                                    )}
                                    {field.is_filterable && (
                                        <Badge variant="secondary">
                                            Filter
                                        </Badge>
                                    )}
                                    {field.is_importable && (
                                        <Badge variant="secondary">
                                            Import
                                        </Badge>
                                    )}
                                </TableCell>
                                <TableCell className="capitalize">
                                    {field.telecaller_access}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {field.values_count}
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link
                                            href={CustomFieldController.edit(
                                                field.id,
                                            )}
                                        >
                                            Edit
                                        </Link>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            router.post(
                                                field.archived
                                                    ? CustomFieldController.restore.url(
                                                          field.id,
                                                      )
                                                    : CustomFieldController.archive.url(
                                                          field.id,
                                                      ),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {field.archived ? 'Restore' : 'Archive'}
                                    </Button>
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
            </PageBody>
        </AppLayout>
    );
}
