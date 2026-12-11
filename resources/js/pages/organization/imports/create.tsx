import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ImportController from '@/actions/App/Http/Controllers/Organization/ImportController';
import { FormField, FormSection } from '@/components/form-field';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';

export default function ImportsCreate({
    limits,
}: {
    limits: { maxFileMb: number; maxRows: number };
}) {
    const form = useForm<{ file: File | null }>({ file: null });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(ImportController.store(), { forceFormData: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Imports', href: ImportController.index() },
                { title: 'New import', href: ImportController.create() },
            ]}
        >
            <Head title="New import" />
            <PageBody>
                <PageHeader
                    title="New import"
                    description="Step 1 of 3: upload the file. Next you choose which column is which, then you see every row checked before anything is imported."
                />
                <form onSubmit={submit} className="space-y-6">
                    <FormSection
                        title="File"
                        description="The first sheet is read. Its first row must hold the column names."
                    >
                        <FormField
                            label="Excel or CSV file"
                            htmlFor="file"
                            error={form.errors.file}
                            hint={`.xlsx or .csv, up to ${limits.maxFileMb} MB and ${limits.maxRows.toLocaleString()} rows. Name and mobile number are required for every lead.`}
                        >
                            <Input
                                id="file"
                                type="file"
                                accept=".xlsx,.csv"
                                onChange={(event) =>
                                    form.setData(
                                        'file',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </FormField>
                        {form.progress && (
                            <progress
                                className="w-full"
                                value={form.progress.percentage}
                                max={100}
                            />
                        )}
                    </FormSection>
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={ImportController.index()}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.file}
                        >
                            {form.processing && <Spinner />}
                            Upload and continue
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
