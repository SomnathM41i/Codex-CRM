import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Organization/UserController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    status: 'active' | 'inactive';
    role: string | null;
    teams: { name: string | null; member_role: 'manager' | 'telecaller' }[];
    last_login_at: string | null;
};

type Props = {
    users: Paginated<UserRow>;
    filters: { search?: string; role?: number; status?: string };
    roles: { id: number; name: string }[];
};

export default function UsersIndex({ users, filters, roles }: Props) {
    const { can } = usePermissions();
    const { organization } = usePage().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const canManage = can('users.manage');

    const apply = (changes: Partial<Props['filters']>) =>
        router.get(
            UserController.index.url(),
            { ...filters, search, ...changes },
            { preserveState: true, replace: true },
        );

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Users', href: UserController.index() }]}
        >
            <Head title="Users" />
            <PageBody>
                <PageHeader
                    title="Users"
                    description="People who can sign in to your organization."
                    actions={
                        canManage && (
                            <Button asChild>
                                <Link href={UserController.create()}>
                                    Add user
                                </Link>
                            </Button>
                        )
                    }
                />

                <form
                    className="flex flex-wrap gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({});
                    }}
                >
                    <Input
                        className="max-w-xs"
                        placeholder="Search name, email or phone"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <NativeSelect
                        className="w-auto"
                        value={filters.role ?? ''}
                        onChange={(e) =>
                            apply({
                                role: e.target.value
                                    ? Number(e.target.value)
                                    : undefined,
                            })
                        }
                    >
                        <option value="">All roles</option>
                        {roles.map((role) => (
                            <option key={role.id} value={role.id}>
                                {role.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        className="w-auto"
                        value={filters.status ?? ''}
                        onChange={(e) =>
                            apply({ status: e.target.value || undefined })
                        }
                    >
                        <option value="">Any status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Deactivated</option>
                    </NativeSelect>
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                </form>

                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>Name</TableHead>
                            <TableHead>Role</TableHead>
                            <TableHead>Teams</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Last login</TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {users.data.length === 0 && (
                            <TableEmpty colSpan={5}>No users match.</TableEmpty>
                        )}
                        {users.data.map((user) => (
                            <TableRow key={user.id}>
                                <TableCell>
                                    {canManage ? (
                                        <Link
                                            href={UserController.edit(user.id)}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {user.name}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">
                                            {user.name}
                                        </span>
                                    )}
                                    <div className="text-xs text-muted-foreground">
                                        {user.email}
                                    </div>
                                </TableCell>
                                <TableCell>{user.role ?? '—'}</TableCell>
                                <TableCell>
                                    {user.teams.length === 0
                                        ? '—'
                                        : user.teams.map((team) => (
                                              <div
                                                  key={`${team.name}-${team.member_role}`}
                                              >
                                                  {team.name}{' '}
                                                  <span className="text-xs text-muted-foreground">
                                                      ({team.member_role})
                                                  </span>
                                              </div>
                                          ))}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            user.status === 'active'
                                                ? 'secondary'
                                                : 'destructive'
                                        }
                                    >
                                        {user.status === 'active'
                                            ? 'Active'
                                            : 'Deactivated'}
                                    </Badge>
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatDateTime(
                                        user.last_login_at,
                                        organization?.timezone,
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
                <Pagination page={users} />
            </PageBody>
        </AppLayout>
    );
}
