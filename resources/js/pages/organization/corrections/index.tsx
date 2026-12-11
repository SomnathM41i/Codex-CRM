import { Head, Link, usePage } from '@inertiajs/react';
import CorrectionController from '@/actions/App/Http/Controllers/Organization/CorrectionController';
import { CorrectionList } from '@/components/leads/correction-list';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { CorrectionItem, Option, Paginated } from '@/types';

export default function CorrectionsIndex({
    requests,
    status,
    statuses,
}: {
    requests: Paginated<CorrectionItem>;
    status: string;
    statuses: Option[];
}) {
    const { organization } = usePage().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Corrections', href: CorrectionController.index() },
            ]}
        >
            <Head title="Corrections" />
            <PageBody>
                <PageHeader
                    title="Correction requests"
                    description="Changes telecallers asked for on leads you can see. Approving applies the change to the lead."
                />
                <div className="flex gap-1">
                    {statuses.map((option) => (
                        <Button
                            key={option.value}
                            size="sm"
                            variant={
                                status === option.value ? 'secondary' : 'ghost'
                            }
                            asChild
                        >
                            <Link
                                href={CorrectionController.index({
                                    query: { status: option.value },
                                })}
                            >
                                {option.label}
                            </Link>
                        </Button>
                    ))}
                </div>
                {requests.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing here.
                    </p>
                ) : (
                    <CorrectionList
                        items={requests.data}
                        timezone={organization?.timezone}
                        showLead
                    />
                )}
                <Pagination page={requests} />
            </PageBody>
        </AppLayout>
    );
}
