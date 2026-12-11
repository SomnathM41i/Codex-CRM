import { Head, useForm } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Platform/OrganizationController';
import type { OrganizationSettings } from '@/components/organization-profile-fields';
import { OrganizationProfileFields } from '@/components/organization-profile-fields';
import { PageBody, PageHeader } from '@/components/page-header';
import { ReasonDialog } from '@/components/reason-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes/platform';

type Props = {
    organization: {
        id: number;
        name: string;
        code: string;
        status: 'active' | 'suspended' | 'terminated';
        business_type: string;
        suspended_at: string | null;
        email: string | null;
        phone: string | null;
        address: string | null;
        timezone: string;
        default_country: string;
        settings: OrganizationSettings;
    };
    timezones: string[];
    countries: string[];
};

export default function EditOrganization({
    organization,
    timezones,
    countries,
}: Props) {
    const form = useForm({
        name: organization.name,
        email: organization.email ?? '',
        phone: organization.phone ?? '',
        address: organization.address ?? '',
        timezone: organization.timezone,
        default_country: organization.default_country,
        settings: organization.settings,
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Organizations', href: dashboard() },
                {
                    title: organization.name,
                    href: OrganizationController.edit(organization.id),
                },
            ]}
        >
            <Head title={organization.name} />
            <PageBody>
                <PageHeader
                    title={organization.name}
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="font-mono">
                                {organization.code}
                            </span>
                            ·<span>{organization.business_type}</span>
                            <Badge
                                variant={
                                    organization.status === 'active'
                                        ? 'default'
                                        : 'destructive'
                                }
                            >
                                {organization.status}
                            </Badge>
                            {organization.suspended_at && (
                                <span>
                                    since{' '}
                                    {formatDateTime(organization.suspended_at)}
                                </span>
                            )}
                        </span>
                    }
                    actions={
                        organization.status === 'active' ? (
                            <ReasonDialog
                                trigger={
                                    <Button variant="destructive">
                                        Suspend
                                    </Button>
                                }
                                title={`Suspend ${organization.name}?`}
                                description="All its users are signed out immediately and cannot log in until the organization is reactivated. No data is deleted."
                                url={OrganizationController.suspend.url(
                                    organization.id,
                                )}
                                confirmLabel="Suspend organization"
                                destructive
                            />
                        ) : organization.status === 'suspended' ? (
                            <ReasonDialog
                                trigger={<Button>Reactivate</Button>}
                                title={`Reactivate ${organization.name}?`}
                                description="Its users can log in again."
                                url={OrganizationController.reactivate.url(
                                    organization.id,
                                )}
                                confirmLabel="Reactivate organization"
                            />
                        ) : null
                    }
                />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(
                            OrganizationController.update.url(organization.id),
                            { preserveScroll: true },
                        );
                    }}
                >
                    <OrganizationProfileFields
                        data={form.data}
                        errors={form.errors}
                        setData={form.setData}
                        timezones={timezones}
                        countries={countries}
                    />
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={form.processing || !form.isDirty}
                        >
                            Save changes
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
