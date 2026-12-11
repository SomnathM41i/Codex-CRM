import { Head, Link, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import RoleController from '@/actions/App/Http/Controllers/Organization/RoleController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';

type RoleRow = {
    id: number;
    name: string;
    description: string | null;
    is_system: boolean;
    locked: boolean;
    editable: boolean;
    permissions: string[];
    users_count: number;
};

export default function RolesIndex({ roles }: { roles: RoleRow[] }) {
    return (
        <AppLayout
            breadcrumbs={[{ title: 'Roles', href: RoleController.index() }]}
        >
            <Head title="Roles" />
            <PageBody>
                <PageHeader
                    title="Roles"
                    description="A role is a set of permissions. Each user has one role."
                    actions={
                        <Button asChild>
                            <Link href={RoleController.create()}>New role</Link>
                        </Button>
                    }
                />
                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>Role</TableHead>
                            <TableHead className="text-right">
                                Permissions
                            </TableHead>
                            <TableHead className="text-right">Users</TableHead>
                            <TableHead />
                        </tr>
                    </TableHeader>
                    <tbody>
                        {roles.map((role) => (
                            <TableRow key={role.id}>
                                <TableCell>
                                    <div className="flex items-center gap-2 font-medium">
                                        {role.name}
                                        {role.is_system && (
                                            <Badge variant="secondary">
                                                Built-in
                                            </Badge>
                                        )}
                                        {role.locked && (
                                            <Lock
                                                className="size-3.5 text-muted-foreground"
                                                aria-label="Locked"
                                            />
                                        )}
                                    </div>
                                    {role.description && (
                                        <div className="text-xs text-muted-foreground">
                                            {role.description}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {role.permissions.length}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {role.users_count}
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    {role.editable && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={RoleController.edit(
                                                    role.id,
                                                )}
                                            >
                                                Edit
                                            </Link>
                                        </Button>
                                    )}
                                    {!role.is_system &&
                                        role.users_count === 0 &&
                                        role.editable && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive"
                                                onClick={() => {
                                                    if (
                                                        confirm(
                                                            `Delete the role "${role.name}"?`,
                                                        )
                                                    ) {
                                                        router.delete(
                                                            RoleController.destroy.url(
                                                                role.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                Delete
                                            </Button>
                                        )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
            </PageBody>
        </AppLayout>
    );
}
