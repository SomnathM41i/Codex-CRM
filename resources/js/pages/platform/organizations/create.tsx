import { Head, Link, useForm } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Platform/OrganizationController';
import { FormField, FormSection } from '@/components/form-field';
import type { OrganizationSettings } from '@/components/organization-profile-fields';
import { OrganizationProfileFields } from '@/components/organization-profile-fields';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes/platform';

type Props = {
    businessTypes: { id: number; name: string; description: string | null }[];
    timezones: string[];
    countries: string[];
    defaults: {
        timezone: string;
        default_country: string;
        settings: OrganizationSettings;
    };
};

export default function CreateOrganization({
    businessTypes,
    timezones,
    countries,
    defaults,
}: Props) {
    const form = useForm({
        name: '',
        code: '',
        business_type_id: businessTypes[0]?.id ?? '',
        email: '',
        phone: '',
        address: '',
        timezone: defaults.timezone,
        default_country: defaults.default_country,
        settings: defaults.settings,
        admin: {
            name: '',
            email: '',
            phone: '',
            password: '',
            password_confirmation: '',
        },
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const setAdmin = (key: keyof typeof form.data.admin, value: string) =>
        form.setData('admin', { ...form.data.admin, [key]: value });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Organizations', href: dashboard() },
                {
                    title: 'New organization',
                    href: OrganizationController.create(),
                },
            ]}
        >
            <Head title="New organization" />
            <PageBody>
                <PageHeader
                    title="New organization"
                    description="Creates the organization with default roles, lead statuses and sources, and its first Client Admin."
                />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(OrganizationController.store.url());
                    }}
                >
                    <FormSection
                        title="Organization"
                        description="The code and business type cannot be changed later."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                label="Code"
                                htmlFor="code"
                                error={errors.code}
                                hint="Short unique code, e.g. ACME. Letters, numbers, - and _."
                            >
                                <Input
                                    id="code"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    required
                                    maxLength={30}
                                />
                            </FormField>
                            <FormField
                                label="Business type"
                                htmlFor="business_type_id"
                                error={errors.business_type_id}
                                hint="Decides the starter custom fields."
                            >
                                <NativeSelect
                                    id="business_type_id"
                                    value={form.data.business_type_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'business_type_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {businessTypes.map((type) => (
                                        <option key={type.id} value={type.id}>
                                            {type.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                        </div>
                    </FormSection>

                    <OrganizationProfileFields
                        data={form.data}
                        errors={errors}
                        setData={form.setData}
                        timezones={timezones}
                        countries={countries}
                    />

                    <FormSection
                        title="First Client Admin"
                        description="This person can then add the organization's other users. Share the password with them securely."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                label="Name"
                                htmlFor="admin_name"
                                error={errors['admin.name']}
                            >
                                <Input
                                    id="admin_name"
                                    value={form.data.admin.name}
                                    onChange={(e) =>
                                        setAdmin('name', e.target.value)
                                    }
                                    required
                                />
                            </FormField>
                            <FormField
                                label="Email (login)"
                                htmlFor="admin_email"
                                error={errors['admin.email']}
                            >
                                <Input
                                    id="admin_email"
                                    type="email"
                                    value={form.data.admin.email}
                                    onChange={(e) =>
                                        setAdmin('email', e.target.value)
                                    }
                                    required
                                />
                            </FormField>
                            <FormField
                                label="Phone"
                                htmlFor="admin_phone"
                                error={errors['admin.phone']}
                            >
                                <Input
                                    id="admin_phone"
                                    value={form.data.admin.phone}
                                    onChange={(e) =>
                                        setAdmin('phone', e.target.value)
                                    }
                                />
                            </FormField>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                label="Password"
                                htmlFor="admin_password"
                                error={errors['admin.password']}
                            >
                                <Input
                                    id="admin_password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={form.data.admin.password}
                                    onChange={(e) =>
                                        setAdmin('password', e.target.value)
                                    }
                                    required
                                />
                            </FormField>
                            <FormField
                                label="Confirm password"
                                htmlFor="admin_password_confirmation"
                            >
                                <Input
                                    id="admin_password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    value={
                                        form.data.admin.password_confirmation
                                    }
                                    onChange={(e) =>
                                        setAdmin(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </FormField>
                        </div>
                    </FormSection>

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={dashboard()}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Create organization
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
