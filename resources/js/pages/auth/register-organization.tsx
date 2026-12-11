import { Head, Link, useForm } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { FormField } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { home, login } from '@/routes';
import { store } from '@/routes/organization-registration';

type Props = {
    businessTypes: { id: number; name: string; description: string | null }[];
    timezones: string[];
    countries: string[];
    defaults: { timezone: string; default_country: string };
};

export default function RegisterOrganization({
    businessTypes,
    timezones,
    countries,
    defaults,
}: Props) {
    const form = useForm({
        name: '',
        business_type_id: businessTypes[0]?.id ?? '',
        phone: '',
        address: '',
        default_country: defaults.default_country,
        timezone: defaults.timezone,
        website: '',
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
        <div className="min-h-svh bg-muted/40 px-4 py-10">
            <Head title="Register your organization" />
            <div className="mx-auto max-w-2xl">
                <Link
                    href={home()}
                    className="mb-6 flex items-center justify-center gap-2 font-semibold"
                >
                    <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">
                        <AppLogoIcon className="size-5 fill-current" />
                    </span>
                    Codex CRM Solutions
                </Link>

                <div className="rounded-xl border bg-background p-6 shadow-sm md:p-8">
                    <h1 className="text-2xl font-semibold">
                        Register your organization
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Your organization is ready as soon as you confirm your
                        email. You will be its admin and can then add your sales
                        managers and telecallers.
                    </p>

                    <form
                        className="mt-8 space-y-8"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(store.url(), {
                                onFinish: () =>
                                    form.setData((data) => ({
                                        ...data,
                                        admin: {
                                            ...data.admin,
                                            password: '',
                                            password_confirmation: '',
                                        },
                                    })),
                            });
                        }}
                    >
                        <fieldset className="space-y-4">
                            <legend className="mb-2 font-medium">
                                Organization
                            </legend>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    label="Organization name"
                                    htmlFor="name"
                                    error={errors.name}
                                    className="sm:col-span-2"
                                >
                                    <Input
                                        id="name"
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                        required
                                        autoFocus
                                        maxLength={150}
                                        autoComplete="organization"
                                    />
                                </FormField>
                                <FormField
                                    label="Business type"
                                    htmlFor="business_type_id"
                                    error={errors.business_type_id}
                                    hint="Sets up starter lead fields for your business."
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
                                            <option
                                                key={type.id}
                                                value={type.id}
                                            >
                                                {type.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField
                                    label="Office phone (optional)"
                                    htmlFor="phone"
                                    error={errors.phone}
                                >
                                    <Input
                                        id="phone"
                                        type="tel"
                                        value={form.data.phone}
                                        onChange={(e) =>
                                            form.setData(
                                                'phone',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={32}
                                    />
                                </FormField>
                                <FormField
                                    label="City / address (optional)"
                                    htmlFor="address"
                                    error={errors.address}
                                    className="sm:col-span-2"
                                >
                                    <Textarea
                                        id="address"
                                        rows={2}
                                        value={form.data.address}
                                        onChange={(e) =>
                                            form.setData(
                                                'address',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={1000}
                                    />
                                </FormField>
                                <FormField
                                    label="Country"
                                    htmlFor="default_country"
                                    error={errors.default_country}
                                    hint="Phone numbers without a country code are read as this country."
                                >
                                    <NativeSelect
                                        id="default_country"
                                        value={form.data.default_country}
                                        onChange={(e) =>
                                            form.setData(
                                                'default_country',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {countries.map((country) => (
                                            <option
                                                key={country}
                                                value={country}
                                            >
                                                {country}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField
                                    label="Timezone"
                                    htmlFor="timezone"
                                    error={errors.timezone}
                                >
                                    <NativeSelect
                                        id="timezone"
                                        value={form.data.timezone}
                                        onChange={(e) =>
                                            form.setData(
                                                'timezone',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {timezones.map((zone) => (
                                            <option key={zone} value={zone}>
                                                {zone}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                            </div>
                        </fieldset>

                        <fieldset className="space-y-4">
                            <legend className="mb-2 font-medium">
                                Your admin account
                            </legend>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    label="Your full name"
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
                                        maxLength={150}
                                        autoComplete="name"
                                    />
                                </FormField>
                                <FormField
                                    label="Mobile number"
                                    htmlFor="admin_phone"
                                    error={errors['admin.phone']}
                                >
                                    <Input
                                        id="admin_phone"
                                        type="tel"
                                        value={form.data.admin.phone}
                                        onChange={(e) =>
                                            setAdmin('phone', e.target.value)
                                        }
                                        required
                                        maxLength={32}
                                        autoComplete="tel"
                                    />
                                </FormField>
                                <FormField
                                    label="Email"
                                    htmlFor="admin_email"
                                    error={errors['admin.email']}
                                    hint="We send a confirmation link here. You also log in with it."
                                    className="sm:col-span-2"
                                >
                                    <Input
                                        id="admin_email"
                                        type="email"
                                        value={form.data.admin.email}
                                        onChange={(e) =>
                                            setAdmin('email', e.target.value)
                                        }
                                        required
                                        maxLength={255}
                                        autoComplete="email"
                                    />
                                </FormField>
                                <FormField
                                    label="Password"
                                    htmlFor="admin_password"
                                    error={errors['admin.password']}
                                >
                                    <PasswordInput
                                        id="admin_password"
                                        value={form.data.admin.password}
                                        onChange={(e) =>
                                            setAdmin('password', e.target.value)
                                        }
                                        required
                                        autoComplete="new-password"
                                    />
                                </FormField>
                                <FormField
                                    label="Confirm password"
                                    htmlFor="admin_password_confirmation"
                                >
                                    <PasswordInput
                                        id="admin_password_confirmation"
                                        value={
                                            form.data.admin
                                                .password_confirmation
                                        }
                                        onChange={(e) =>
                                            setAdmin(
                                                'password_confirmation',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        autoComplete="new-password"
                                    />
                                </FormField>
                            </div>
                        </fieldset>

                        {/* Honeypot: invisible to people; bots that fill it are refused. */}
                        <div className="hidden" aria-hidden="true">
                            <label htmlFor="website">Website</label>
                            <input
                                id="website"
                                tabIndex={-1}
                                autoComplete="off"
                                value={form.data.website}
                                onChange={(e) =>
                                    form.setData('website', e.target.value)
                                }
                            />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Create organization
                        </Button>
                    </form>
                </div>

                <p className="mt-6 text-center text-sm text-muted-foreground">
                    Already registered?{' '}
                    <Link
                        href={login()}
                        className="text-foreground underline underline-offset-4"
                    >
                        Log in
                    </Link>
                </p>
            </div>
        </div>
    );
}
