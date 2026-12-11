import { Head, Link, useForm } from '@inertiajs/react';
import RoleController from '@/actions/App/Http/Controllers/Organization/RoleController';
import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type Catalogue = {
    group: string;
    permissions: { name: string; label: string; grantable: boolean }[];
}[];

type Props = {
    role: {
        id: number;
        name: string;
        description: string | null;
        is_system: boolean;
        permissions: string[];
    } | null;
    catalogue: Catalogue;
};

const groupTitles: Record<string, string> = {
    organization: 'Organization',
    users: 'Users & roles',
    teams: 'Sales teams',
    imports: 'Imports',
    leads: 'Leads',
    assignments: 'Assignment',
    reviews: 'Review queue',
    communications: 'Calls, notes & follow-ups',
    corrections: 'Corrections',
    reports: 'Reports & exports',
};

export default function RoleForm({ role, catalogue }: Props) {
    const form = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        permissions: role?.permissions ?? ([] as string[]),
    });
    const title = role ? `Edit ${role.name}` : 'New role';

    const toggle = (name: string, checked: boolean) =>
        form.setData(
            'permissions',
            checked
                ? [...form.data.permissions, name]
                : form.data.permissions.filter((p) => p !== name),
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Roles', href: RoleController.index() },
                {
                    title,
                    href: role
                        ? RoleController.edit(role.id)
                        : RoleController.create(),
                },
            ]}
        >
            <Head title={title} />
            <PageBody>
                <PageHeader
                    title={title}
                    description="Scope comes from the permission: “all” covers the whole organization, “team” covers the sales teams the person manages."
                />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();

                        if (role) {
                            form.put(RoleController.update.url(role.id));
                        } else {
                            form.post(RoleController.store.url());
                        }
                    }}
                >
                    <FormSection title="Role">
                        <FormField
                            label="Name"
                            htmlFor="name"
                            error={form.errors.name}
                            hint={
                                role?.is_system
                                    ? 'Built-in roles keep their name.'
                                    : undefined
                            }
                        >
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                                maxLength={60}
                                disabled={role?.is_system}
                            />
                        </FormField>
                        <FormField
                            label="Description"
                            htmlFor="description"
                            error={form.errors.description}
                        >
                            <Textarea
                                id="description"
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                rows={2}
                                maxLength={255}
                            />
                        </FormField>
                    </FormSection>

                    <FormSection
                        title="Permissions"
                        description="Permissions you do not have yourself cannot be given."
                    >
                        <InputError message={form.errors.permissions} />
                        {catalogue.map((group) => (
                            <fieldset key={group.group} className="space-y-2">
                                <legend className="mb-1 text-sm font-medium">
                                    {groupTitles[group.group] ?? group.group}
                                </legend>
                                {group.permissions.map((permission) => (
                                    <label
                                        key={permission.name}
                                        className="flex items-start gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.permissions.includes(
                                                permission.name,
                                            )}
                                            disabled={!permission.grantable}
                                            onCheckedChange={(checked) =>
                                                toggle(
                                                    permission.name,
                                                    checked === true,
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span>
                                            {permission.label}
                                            <span className="ml-2 font-mono text-xs text-muted-foreground">
                                                {permission.name}
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </fieldset>
                        ))}
                    </FormSection>

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={RoleController.index()}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {role ? 'Save role' : 'Create role'}
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
