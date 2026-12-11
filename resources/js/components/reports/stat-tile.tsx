import type { ReactNode } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

/** One headline number with its label and an optional line of context. */
export function StatTile({
    label,
    value,
    hint,
}: {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
}) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4">
                <p className="text-sm text-muted-foreground">{label}</p>
                <CardTitle className="text-2xl font-semibold tabular-nums">
                    {value}
                </CardTitle>
            </CardHeader>
            {hint && (
                <CardContent className="px-4 text-xs text-muted-foreground">
                    {hint}
                </CardContent>
            )}
        </Card>
    );
}

export function percent(part: number, whole: number): string {
    return whole > 0 ? `${Math.round((part / whole) * 100)}%` : '—';
}

/** Talk time: "2 h 05 m", "14 m", "40 s". */
export function talkTime(seconds: number): string {
    if (seconds < 60) {
        return `${seconds} s`;
    }

    const minutes = Math.round(seconds / 60);

    return minutes < 60
        ? `${minutes} m`
        : `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')} m`;
}
