import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { temperatureClass } from '@/types/leads';

export function StatusBadge({
    status,
}: {
    status: { name: string; color: string | null } | null;
}) {
    if (!status) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <Badge variant="outline" className="gap-1.5 font-normal">
            <span
                className="size-2 rounded-full"
                style={{ backgroundColor: status.color ?? '#94a3b8' }}
                aria-hidden
            />
            {status.name}
        </Badge>
    );
}

export function TemperatureBadge({ value }: { value: string | null }) {
    if (!value) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span
            className={cn(
                'inline-flex rounded-md px-2 py-0.5 text-xs font-medium capitalize',
                temperatureClass[value],
            )}
        >
            {value}
        </span>
    );
}
