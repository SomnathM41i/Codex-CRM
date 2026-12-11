import { Head, useForm } from '@inertiajs/react';
import OrganizationSettingsController from '@/actions/App/Http/Controllers/Organization/OrganizationSettingsController';
import type { OrganizationSettings } from '@/components/organization-profile-fields';
import { OrganizationProfileFields } from '@/components/organization-profile-fields';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';

type Props = {
    organization: {
        name: string;
        code: string;
        email: string | null;
        phone: string | null;
        address: string | null;
        timezone: string;
        default_country: string;
        settings: OrganizationSettings;
    };
    timezones: string[];
    countries: string[];
    maxAssignmentDays: number;
};

export default function OrganizationSettingsPage({
    organization,
    timezones,
    countries,
    maxAssignmentDays,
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
                {
                    title: 'Organization settings',
                    href: OrganizationSettingsController.edit(),
                },
            ]}
        >
            <Head title="Organization settings" />
            <PageBody>
                <PageHeader
                    title="Organization settings"
                    description={`Organization code ${organization.code}`}
                />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(OrganizationSettingsController.update.url(), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <OrganizationProfileFields
                        data={form.data}
                        errors={form.errors}
                        setData={form.setData}
                        timezones={timezones}
                        countries={countries}
                        maxAssignmentDays={maxAssignmentDays}
                    />
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={form.processing || !form.isDirty}
                        >
                            Save settings
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
