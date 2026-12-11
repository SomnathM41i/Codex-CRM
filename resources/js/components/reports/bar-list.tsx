/**
 * A ranked list of counts with one bar per row. One series, one hue: the label and the number
 * are always printed, so the bar only helps compare sizes. An optional colour dot repeats the
 * organization's own status colour next to the name.
 */
export function BarList({
    items,
    empty = 'Nothing in this period.',
}: {
    items: {
        key: string | number;
        label: string;
        total: number;
        dot?: string | null;
    }[];
    empty?: string;
}) {
    const max = Math.max(0, ...items.map((item) => item.total));
    const sum = items.reduce((acc, item) => acc + item.total, 0);

    if (items.length === 0 || max === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="space-y-2">
            {items.map((item) => (
                <li
                    key={item.key}
                    className="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 text-sm"
                    title={`${item.label}: ${item.total.toLocaleString()} (${Math.round((item.total / sum) * 100)}%)`}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        {item.dot && (
                            <span
                                aria-hidden
                                className="size-2 shrink-0 rounded-full"
                                style={{ backgroundColor: item.dot }}
                            />
                        )}
                        <span className="truncate">{item.label}</span>
                    </span>
                    <span className="h-2 rounded-full bg-muted">
                        <span
                            className="block h-2 rounded-full bg-primary/80"
                            style={{
                                width: `${Math.max(2, (item.total / max) * 100)}%`,
                            }}
                        />
                    </span>
                    <span className="text-right tabular-nums">
                        {item.total.toLocaleString()}
                    </span>
                </li>
            ))}
        </ul>
    );
}
