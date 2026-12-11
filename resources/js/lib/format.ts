/** Date-time in the organization's timezone (or the browser's when none is known). */
export function formatDateTime(
    iso: string | null | undefined,
    timeZone?: string | null,
): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timeZone ?? undefined,
    }).format(new Date(iso));
}

export function formatDate(
    iso: string | null | undefined,
    timeZone?: string | null,
): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeZone: timeZone ?? undefined,
    }).format(new Date(iso));
}
