import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import TeamController from '@/actions/App/Http/Controllers/Organization/TeamController';
import TeamMemberController from '@/actions/App/Http/Controllers/Organization/TeamMemberController';
import { FormField } from '@/components/form-field';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';

type Member = {
    id: number;
    user_id: number;
    name: string | null;
    email: string | null;
    user_active: boolean;
    member_role: 'manager' | 'telecaller';
    joined_at: string;
    left_at: string | null;
    added_by: string | null;
    removed_by: string | null;
};

type Candidate = {
    id: number;
    name: string;
    role: string | null;
    can_be_telecaller: boolean;
    can_be_manager: boolean;
    current_telecaller_team: string | null;
};

type Props = {
    team: {
        id: number;
        name: string;
        description: string | null;
        is_active: boolean;
    };
    members: Member[];
    history: Member[];
    candidates: Candidate[];
    canManage: boolean;
};

export default function TeamShow({
    team,
    members,
    history,
    candidates,
    canManage,
}: Props) {
    const { organization } = usePage().props;
    const tz = organization?.timezone;
    const managers = members.filter((m) => m.member_role === 'manager');
    const telecallers = members.filter((m) => m.member_role === 'telecaller');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales teams', href: TeamController.index() },
                { title: team.name, href: TeamController.show(team.id) },
            ]}
        >
            <Head title={team.name} />
            <PageBody>
                <PageHeader
                    title={team.name}
                    description={
                        <span className="flex items-center gap-2">
                            <Badge
                                variant={
                                    team.is_active ? 'secondary' : 'outline'
                                }
                            >
                                {team.is_active ? 'Active' : 'Inactive'}
                            </Badge>
                            {team.description}
                        </span>
                    }
                    actions={
                        canManage && (
                            <Button variant="outline" asChild>
                                <Link href={TeamController.edit(team.id)}>
                                    Edit team
                                </Link>
                            </Button>
                        )
                    }
                />

                {canManage && team.is_active && (
                    <AddMemberForm
                        teamId={team.id}
                        candidates={candidates}
                        members={members}
                    />
                )}

                <MemberTable
                    title={`Managers (${managers.length})`}
                    members={managers}
                    teamId={team.id}
                    canManage={canManage}
                    tz={tz}
                    empty="No manager yet."
                />
                <MemberTable
                    title={`Telecallers (${telecallers.length})`}
                    members={telecallers}
                    teamId={team.id}
                    canManage={canManage}
                    tz={tz}
                    empty="No telecallers yet."
                />

                <section className="space-y-2">
                    <h2 className="font-medium">Membership history</h2>
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>Person</TableHead>
                                <TableHead>Role</TableHead>
                                <TableHead>Joined</TableHead>
                                <TableHead>Left</TableHead>
                                <TableHead>Removed by</TableHead>
                            </tr>
                        </TableHeader>
                        <tbody>
                            {history.length === 0 && (
                                <TableEmpty colSpan={5}>
                                    Nobody has left this team.
                                </TableEmpty>
                            )}
                            {history.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell>{m.name}</TableCell>
                                    <TableCell className="capitalize">
                                        {m.member_role}
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(m.joined_at, tz)}
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(m.left_at, tz)}
                                    </TableCell>
                                    <TableCell>{m.removed_by ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </section>
            </PageBody>
        </AppLayout>
    );
}

function MemberTable({
    title,
    members,
    teamId,
    canManage,
    tz,
    empty,
}: {
    title: string;
    members: Member[];
    teamId: number;
    canManage: boolean;
    tz?: string;
    empty: string;
}) {
    return (
        <section className="space-y-2">
            <h2 className="font-medium">{title}</h2>
            <Table>
                <TableHeader>
                    <tr>
                        <TableHead>Person</TableHead>
                        <TableHead>Member since</TableHead>
                        <TableHead>Added by</TableHead>
                        <TableHead />
                    </tr>
                </TableHeader>
                <tbody>
                    {members.length === 0 && (
                        <TableEmpty colSpan={4}>{empty}</TableEmpty>
                    )}
                    {members.map((m) => (
                        <TableRow key={m.id}>
                            <TableCell>
                                <span className="font-medium">{m.name}</span>
                                {!m.user_active && (
                                    <Badge
                                        variant="destructive"
                                        className="ml-2"
                                    >
                                        Deactivated
                                    </Badge>
                                )}
                                <div className="text-xs text-muted-foreground">
                                    {m.email}
                                </div>
                            </TableCell>
                            <TableCell>{formatDate(m.joined_at, tz)}</TableCell>
                            <TableCell>{m.added_by ?? '—'}</TableCell>
                            <TableCell className="text-right">
                                {canManage && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `Remove ${m.name} from this team? Their past work stays in the team history.`,
                                                )
                                            ) {
                                                router.delete(
                                                    TeamMemberController.destroy.url(
                                                        {
                                                            team: teamId,
                                                            member: m.id,
                                                        },
                                                    ),
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        Remove
                                    </Button>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </tbody>
            </Table>
        </section>
    );
}

function AddMemberForm({
    teamId,
    candidates,
    members,
}: {
    teamId: number;
    candidates: Candidate[];
    members: Member[];
}) {
    const form = useForm({
        user_id: '' as number | '',
        member_role: 'telecaller' as 'manager' | 'telecaller',
    });
    const memberIds = new Set(members.map((m) => m.user_id));
    const eligible = candidates.filter(
        (c) =>
            !memberIds.has(c.id) &&
            (form.data.member_role === 'telecaller'
                ? c.can_be_telecaller
                : c.can_be_manager),
    );
    const selected = eligible.find((c) => c.id === form.data.user_id);

    return (
        <form
            className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(TeamMemberController.store.url(teamId), {
                    preserveScroll: true,
                    onSuccess: () => form.reset('user_id'),
                });
            }}
        >
            <FormField
                label="Add as"
                htmlFor="member_role"
                error={form.errors.member_role}
            >
                <NativeSelect
                    id="member_role"
                    className="w-40"
                    value={form.data.member_role}
                    onChange={(e) =>
                        form.setData({
                            member_role: e.target.value as
                                'manager' | 'telecaller',
                            user_id: '',
                        })
                    }
                >
                    <option value="telecaller">Telecaller</option>
                    <option value="manager">Manager</option>
                </NativeSelect>
            </FormField>
            <FormField
                label="Person"
                htmlFor="user_id"
                error={form.errors.user_id}
                className="min-w-64 flex-1"
                hint={
                    selected?.current_telecaller_team
                        ? `Currently in ${selected.current_telecaller_team}; adding moves them to this team.`
                        : undefined
                }
            >
                <NativeSelect
                    id="user_id"
                    value={form.data.user_id}
                    onChange={(e) =>
                        form.setData(
                            'user_id',
                            e.target.value ? Number(e.target.value) : '',
                        )
                    }
                    required
                >
                    <option value="">Choose a person…</option>
                    {eligible.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name} {c.role ? `(${c.role})` : ''}
                            {c.current_telecaller_team
                                ? ` — in ${c.current_telecaller_team}`
                                : ''}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <Button
                type="submit"
                disabled={form.processing || form.data.user_id === ''}
            >
                Add to team
            </Button>
        </form>
    );
}
