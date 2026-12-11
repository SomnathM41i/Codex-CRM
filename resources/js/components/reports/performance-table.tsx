import { percent, talkTime } from '@/components/reports/stat-tile';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { PerformanceMetrics, PerformanceRow } from '@/types';

/** Work per person. With `compact`, only the columns the dashboard needs. */
export function PerformanceTable({
    rows,
    totals,
    compact = false,
    empty = 'No activity in this period.',
}: {
    rows: PerformanceRow[];
    totals?: PerformanceMetrics;
    compact?: boolean;
    empty?: string;
}) {
    const columns = compact ? 4 : 10;

    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>Person</TableHead>
                    {!compact && (
                        <TableHead className="text-right">Assigned</TableHead>
                    )}
                    <TableHead className="text-right">Calls</TableHead>
                    {!compact && (
                        <>
                            <TableHead className="text-right">
                                Connected
                            </TableHead>
                            <TableHead className="text-right">
                                Talk time
                            </TableHead>
                        </>
                    )}
                    <TableHead className="text-right">
                        Follow-ups done
                    </TableHead>
                    {!compact && (
                        <TableHead className="text-right">
                            Overdue now
                        </TableHead>
                    )}
                    <TableHead className="text-right">Converted</TableHead>
                    {!compact && (
                        <>
                            <TableHead className="text-right">Lost</TableHead>
                            <TableHead className="text-right">
                                Win rate
                            </TableHead>
                        </>
                    )}
                </TableRow>
            </TableHeader>
            <tbody>
                {rows.length === 0 && (
                    <TableEmpty colSpan={columns}>{empty}</TableEmpty>
                )}
                {rows.map((row) => (
                    <Row key={row.user_id} row={row} compact={compact} />
                ))}
                {totals && rows.length > 1 && (
                    <Row
                        row={{
                            ...totals,
                            user_id: 0,
                            name: 'Total',
                            active: true,
                        }}
                        compact={compact}
                        total
                    />
                )}
            </tbody>
        </Table>
    );
}

function Row({
    row,
    compact,
    total = false,
}: {
    row: PerformanceRow;
    compact: boolean;
    total?: boolean;
}) {
    const n = (value: number) => value.toLocaleString();

    return (
        <TableRow className={total ? 'font-medium' : undefined}>
            <TableCell>
                {row.name}
                {!row.active && (
                    <Badge variant="outline" className="ml-2">
                        Inactive
                    </Badge>
                )}
            </TableCell>
            {!compact && (
                <TableCell className="text-right tabular-nums">
                    {n(row.assigned)}
                </TableCell>
            )}
            <TableCell className="text-right tabular-nums">
                {n(row.calls)}
            </TableCell>
            {!compact && (
                <>
                    <TableCell className="text-right tabular-nums">
                        {n(row.connected)}
                        <span className="ml-1 text-xs text-muted-foreground">
                            {percent(row.connected, row.calls)}
                        </span>
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                        {talkTime(row.talk_seconds)}
                    </TableCell>
                </>
            )}
            <TableCell className="text-right tabular-nums">
                {n(row.followups_done)}
            </TableCell>
            {!compact && (
                <TableCell className="text-right tabular-nums">
                    {n(row.overdue)}
                </TableCell>
            )}
            <TableCell className="text-right tabular-nums">
                {n(row.converted)}
            </TableCell>
            {!compact && (
                <>
                    <TableCell className="text-right tabular-nums">
                        {n(row.lost)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                        {percent(row.converted, row.converted + row.lost)}
                    </TableCell>
                </>
            )}
        </TableRow>
    );
}
