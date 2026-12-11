import { Head, Link } from '@inertiajs/react';
import TeamController from '@/actions/App/Http/Controllers/Organization/TeamController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

type TeamRow = {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
    managers: (string | null)[];
    telecallers_count: number;
};

export default function TeamsIndex({ teams }: { teams: TeamRow[] }) {
    const { can } = usePermissions();

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales teams', href: TeamController.index() },
            ]}
        >
            <Head title="Sales teams" />
            <PageBody>
                <PageHeader
                    title="Sales teams"
                    description="A telecaller belongs to one team at a time; a manager can manage several teams."
                    actions={
                        can('teams.manage') && (
                            <Button asChild>
                                <Link href={TeamController.create()}>
                                    New team
                                </Link>
                            </Button>
                        )
                    }
                />
                <Table>
                    <TableHeader>
                        <tr>
                            <TableHead>Team</TableHead>
                            <TableHead>Managers</TableHead>
                            <TableHead className="text-right">
                                Telecallers
                            </TableHead>
                            <TableHead>Status</TableHead>
                        </tr>
                    </TableHeader>
                    <tbody>
                        {teams.length === 0 && (
                            <TableEmpty colSpan={4}>
                                No sales teams yet.
                            </TableEmpty>
                        )}
                        {teams.map((team) => (
                            <TableRow key={team.id}>
                                <TableCell>
                                    <Link
                                        href={TeamController.show(team.id)}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {team.name}
                                    </Link>
                                    {team.description && (
                                        <div className="text-xs text-muted-foreground">
                                            {team.description}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {team.managers.length ? (
                                        team.managers.join(', ')
                                    ) : (
                                        <span className="text-muted-foreground">
                                            No manager
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {team.telecallers_count}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            team.is_active
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                    >
                                        {team.is_active ? 'Active' : 'Inactive'}
                                    </Badge>
                                </TableCell>
                            </TableRow>
                        ))}
                    </tbody>
                </Table>
            </PageBody>
        </AppLayout>
    );
}
