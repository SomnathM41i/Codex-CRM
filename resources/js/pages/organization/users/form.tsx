import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Organization/UserController';
import { FormField, FormSection } from '@/components/form-field';
import { PageBody, PageHeader } from '@/components/page-header';
import { ReasonDialog } from '@/components/reason-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';

type RoleOption = {
    id: number;
    name: string;
    description: string | null;
    assignable: boolean;
};

type EditedUser = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    status: 'active' | 'inactive';
    role_id: number | null;
    is_self: boolean;
    deactivated_at: string | null;
    last_login_at: string | null;
};

type Props = { user: EditedUser | null; roles: RoleOption[] };

export default function UserForm({ user, roles }: Props) {
    const { organization } = usePage().props;
    const firstAssignable = roles.find((role) => role.assignable)?.id ?? '';
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        role_id: user?.role_id ?? firstAssignable,
        password: '',
        password_confirmation: '',
    });
    const selectedRole = roles.find(
        (role) => role.id === Number(form.data.role_id),
    );
    const title = user ? user.name : 'Add user';

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (user) {
            // Passwords are changed with "Set new password", never through this form.
            form.transform((data) => ({
                ...data,
                password: undefined,
                password_confirmation: undefined,
            }));
            form.put(UserController.update.url(user.id));
        } else {
            form.post(UserController.store.url());
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Users', href: UserController.index() },
                {
                    title,
                    href: user
                        ? UserController.edit(user.id)
                        : UserController.create(),
                },
            ]}
        >
            <Head title={title} />
            <PageBody>
                <PageHeader
                    title={title}
                    description={
                        user && (
                            <span className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant={
                                        user.status === 'active'
                                            ? 'secondary'
                                            : 'destructive'
                                    }
                                >
                                    {user.status === 'active'
                                        ? 'Active'
                                        : `Deactivated ${formatDateTime(user.deactivated_at, organization?.timezone)}`}
                                </Badge>
                                <span>
                                    Last login:{' '}
                                    {formatDateTime(
                                        user.last_login_at,
                                        organization?.timezone,
                                    )}
                                </span>
                            </span>
                        )
                    }
                    actions={
                        user &&
                        !user.is_self && <UserAccountActions user={user} />
                    }
                />

                <form className="space-y-6" onSubmit={submit}>
                    <FormSection
                        title="Details"
                        description="The email address is the login name."
                    >
                        <FormField
                            label="Name"
                            htmlFor="name"
                            error={form.errors.name}
                        >
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                                maxLength={150}
                            />
                        </FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                label="Email"
                                htmlFor="email"
                                error={form.errors.email}
                            >
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    required
                                />
                            </FormField>
                            <FormField
                                label="Phone"
                                htmlFor="phone"
                                error={form.errors.phone}
                            >
                                <Input
                                    id="phone"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                />
                            </FormField>
                        </div>
                    </FormSection>

                    <FormSection
                        title="Role"
                        description="Decides what this person can see and do. You can only give roles whose permissions you have yourself."
                    >
                        <FormField
                            label="Role"
                            htmlFor="role_id"
                            error={form.errors.role_id}
                            hint={selectedRole?.description ?? undefined}
                        >
                            <NativeSelect
                                id="role_id"
                                value={form.data.role_id}
                                onChange={(e) =>
                                    form.setData(
                                        'role_id',
                                        Number(e.target.value),
                                    )
                                }
                            >
                                {roles.map((role) => (
                                    <option
                                        key={role.id}
                                        value={role.id}
                                        disabled={!role.assignable}
                                    >
                                        {role.name}
                                        {!role.assignable
                                            ? ' (not allowed for you)'
                                            : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </FormSection>

                    {!user && (
                        <FormSection
                            title="Password"
                            description="Share it with the person securely. They can change it in their settings."
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    label="Password"
                                    htmlFor="password"
                                    error={form.errors.password}
                                >
                                    <Input
                                        id="password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                'password',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </FormField>
                                <FormField
                                    label="Confirm password"
                                    htmlFor="password_confirmation"
                                >
                                    <Input
                                        id="password_confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.password_confirmation}
                                        onChange={(e) =>
                                            form.setData(
                                                'password_confirmation',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </FormField>
                            </div>
                        </FormSection>
                    )}

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={UserController.index()}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {user ? 'Save changes' : 'Add user'}
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}

function UserAccountActions({ user }: { user: EditedUser }) {
    return (
        <>
            <SetPasswordDialog user={user} />
            {user.status === 'active' ? (
                <ReasonDialog
                    trigger={<Button variant="destructive">Deactivate</Button>}
                    title={`Deactivate ${user.name}?`}
                    description="They are signed out immediately and cannot log in. Their calls, notes and history stay in the CRM under their name."
                    url={UserController.deactivate.url(user.id)}
                    confirmLabel="Deactivate"
                    destructive
                />
            ) : (
                <ReasonDialog
                    trigger={<Button>Reactivate</Button>}
                    title={`Reactivate ${user.name}?`}
                    description="They can log in again with their existing password."
                    url={UserController.reactivate.url(user.id)}
                    confirmLabel="Reactivate"
                />
            )}
        </>
    );
}

function SetPasswordDialog({ user }: { user: EditedUser }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ password: '', password_confirmation: '' });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">Set new password</Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(UserController.password.url(user.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>
                            Set a new password for {user.name}
                        </DialogTitle>
                        <DialogDescription>
                            Their other sessions are signed out. Share the new
                            password with them securely.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="New password"
                        htmlFor="new_password"
                        error={form.errors.password}
                    >
                        <Input
                            id="new_password"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            required
                        />
                    </FormField>
                    <FormField
                        label="Confirm password"
                        htmlFor="new_password_confirmation"
                    >
                        <Input
                            id="new_password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                            required
                        />
                    </FormField>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Set password
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
